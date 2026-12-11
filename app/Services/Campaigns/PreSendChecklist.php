<?php

namespace App\Services\Campaigns;

use App\Enums\ConnectionStatus;
use App\Models\Campaign;
use App\Models\Organization;
use App\Services\Limits\MonthlySendQuota;
use App\Services\Sending\DailySendQuota;
use App\Support\Http\SafeUrl;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Pool;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * Checks run before sending. Any "error" blocks the send; "warning" only informs.
 */
class PreSendChecklist
{
    public function __construct(
        private readonly RecipientFreezer $freezer,
        private readonly DailySendQuota $quota,
        private readonly LinkRegistry $links,
        private readonly CampaignApproval $approval,
    ) {}

    /**
     * @return list<array{key: string, status: string, message: string}> status: ok | warning | error
     */
    public function run(Campaign $campaign, Organization $organization, bool $checkLinks = false): array
    {
        $checks = [];
        $add = function (string $key, bool $ok, string $okMessage, string $failMessage, string $failStatus = 'error') use (&$checks) {
            $checks[] = ['key' => $key, 'status' => $ok ? 'ok' : $failStatus, 'message' => $ok ? $okMessage : $failMessage];
        };

        $add('subject', filled($campaign->subject), 'Tiene asunto.', 'Falta el asunto.');
        $add('preheader', filled($campaign->preheader), 'Tiene texto de vista previa.', 'Sin texto de vista previa (recomendado).', 'warning');
        $add('content', filled(strip_tags((string) $campaign->html)), 'Tiene contenido.', 'El contenido está vacío.');
        if ($campaign->usesPastedRecipients()) {
            $add('audience', $campaign->pastedEmails() !== [], 'Destinatarios pegados: '.count($campaign->pastedEmails()).' correos (no se guardan como contactos).', 'Pega los correos de los destinatarios.');
        } else {
            $add('audience', $campaign->audience_id !== null, 'Audiencia elegida.', 'Elige una audiencia.');
        }
        $add('address', filled($organization->physical_address), 'La dirección física de la organización aparecerá en el pie.', 'Falta la dirección física de la organización (obligatoria en el pie).');
        $add('unsubscribe', true, 'Se incluye el enlace de baja y la baja en un clic (List-Unsubscribe).', '');

        $connection = $campaign->mailConnection;
        $add('connection', $connection !== null && $connection->status === ConnectionStatus::Active,
            'La conexión «'.($connection->name ?? '').'» está activa.',
            $connection === null ? 'Elige una conexión de envío.' : "La conexión «{$connection->name}» no está verificada o tiene errores.");

        $recipients = $this->freezer->estimate($campaign);
        if ($campaign->usesPastedRecipients()) {
            $add('recipients', $recipients > 0, "Se enviará a {$recipients} correos pegados (sin los que se dieron de baja o rebotaron).", 'Ninguno de los correos pegados puede recibirla: todos se dieron de baja, rebotaron o se quejaron.');
        } else {
            $add('recipients', $recipients > 0, "Se enviará a {$recipients} contactos suscritos (sin suprimidos).", 'No hay contactos suscritos que cumplan los filtros.');
        }

        if ($connection !== null && $connection->daily_limit !== null) {
            $remaining = (int) $this->quota->remainingToday($connection);
            $add('quota', $remaining >= $recipients,
                "La conexión tiene cupo hoy ({$remaining} restantes).",
                "La conexión solo puede enviar {$remaining} correos más hoy y hay {$recipients} destinatarios: el envío se pausará al llegar al límite.",
                $connection->driver->isGmail() ? 'error' : 'warning');
        }

        if (CampaignApproval::required($organization) && ! $campaign->isAutomation()) {
            $approved = $this->approval->isApproved($campaign);
            $add('approval', $approved,
                'Aprobada por '.($campaign->approver->name ?? 'un aprobador').'.',
                $campaign->approval_status === CampaignApproval::APPROVED
                    ? 'La aprobación se anuló porque la campaña cambió: hace falta aprobarla de nuevo.'
                    : 'Falta la aprobación: esta organización exige aprobar las campañas antes de enviarlas.');
        }

        if ($campaign->isAbTest()) {
            $b = $campaign->variants()->where('label', 'B')->first();
            [$ok, $what] = match ($campaign->ab_type) {
                'subject' => [filled($b?->subject), 'el asunto'],
                'from_name' => [filled($b?->from_name), 'el remitente'],
                default => [filled(strip_tags((string) $b?->html)), 'el contenido'],
            };
            $add('ab', $ok,
                sprintf('Prueba A/B %s: muestra del %d %%, gana la versión con más %s tras %d h.', str_replace('de el ', 'del ', 'de '.$what), (int) $campaign->ab_sample_percent, $campaign->ab_metric === 'opens' ? 'aperturas' : 'clics', (int) $campaign->ab_wait_hours),
                "Prueba A/B: falta {$what} de la versión B.");
        }

        $monthlyRemaining = app(MonthlySendQuota::class)->remaining($organization);

        if ($monthlyRemaining !== null) {
            $add('monthly', $monthlyRemaining >= $recipients,
                "Cupo mensual de la organización suficiente ({$monthlyRemaining} restantes).",
                "Quedan {$monthlyRemaining} envíos del cupo mensual de la organización y hay {$recipients} destinatarios: el envío se pausará al llegar al límite.",
                'warning');
        }

        $host = (string) parse_url((string) config('app.url'), PHP_URL_HOST);
        $add('public_url', self::isPublicHost($host),
            'Las imágenes y los enlaces de baja y rastreo apuntan a '.$host.'.',
            "La dirección de la aplicación (APP_URL) es «{$host}», que no es pública: los destinatarios no verán las imágenes, el enlace de baja no funcionará y no se registrarán aperturas ni clics.",
            'warning');

        $add('test', $campaign->last_test_sent_at !== null, 'Se envió un correo de prueba.', 'Aún no envías un correo de prueba (recomendado).', 'warning');

        if ($checkLinks) {
            $broken = $this->brokenLinks($campaign);
            $add('links', $broken === [], 'Todos los enlaces responden.', 'Enlaces que no responden: '.implode(', ', array_slice($broken, 0, 5)), 'warning');
        }

        return $checks;
    }

    /** Whether recipients can reach the host the emails link to (images, tracking, unsubscribe). */
    public static function isPublicHost(string $host): bool
    {
        $host = strtolower(trim($host, '[]'));

        if ($host === '' || $host === 'localhost' || preg_match('/\.(localhost|test|local|internal)$/', $host)) {
            return false;
        }

        if (filter_var($host, FILTER_VALIDATE_IP) !== false) {
            return filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) !== false;
        }

        return true;
    }

    /**
     * @param  list<array{status: string}>  $checks
     */
    public static function blocks(array $checks): bool
    {
        foreach ($checks as $check) {
            if ($check['status'] === 'error') {
                return true;
            }
        }

        return false;
    }

    /**
     * HEAD (then GET) to each public link, in parallel, without following redirects to
     * internal addresses (SSRF). Links with personalization variables are skipped.
     *
     * @return list<string>
     */
    private function brokenLinks(Campaign $campaign): array
    {
        $urls = array_values(array_filter(
            array_slice($this->links->extract((string) $campaign->html), 0, 40),
            fn (string $url) => ! str_contains($url, '{{'),
        ));

        $broken = [];
        $checkable = [];

        foreach ($urls as $url) {
            SafeUrl::isPublic($url) ? $checkable[] = $url : $broken[] = $url;
        }

        try {
            $responses = Http::pool(fn (Pool $pool) => array_map(
                fn (string $url) => $pool->as($url)->withOptions(['allow_redirects' => false])->timeout(8)->head($url),
                $checkable,
            ));
        } catch (ConnectionException) {
            return $broken;
        }

        foreach ($checkable as $url) {
            $response = $responses[$url] ?? null;
            $status = $response instanceof Response ? $response->status() : 0;

            // 3xx is fine (not followed on purpose); 405 = HEAD not allowed by the site.
            if ($status === 0 || ($status >= 400 && $status !== 405)) {
                $broken[] = $url;
            }
        }

        return $broken;
    }
}
