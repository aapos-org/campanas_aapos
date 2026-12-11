<?php

namespace App\Console\Commands\Mailchimp;

use App\Console\Commands\Mailchimp\Concerns\ResolvesOrganization;
use App\Models\Campaign;
use App\Services\Mailchimp\MailchimpBackup;
use App\Support\Audit;
use App\Support\Tenancy\CurrentOrganization;
use Illuminate\Console\Command;

/**
 * Fills «Enviada a» of the historic Mailchimp campaigns with the list (and segment) name they
 * were sent to, as recorded in the backup. Useful for lists deleted in Mailchimp, which have
 * no audience here. Only that field changes; the history load is not touched.
 */
class HistoryAudiencesCommand extends Command
{
    use ResolvesOrganization;

    protected $signature = 'mailchimp:history-audiences
        {--snapshot=default : Respaldo de donde leer}
        {--organization= : Slug de la organización (por defecto, la primera)}
        {--dry-run : Solo contar, sin guardar}';

    protected $description = 'Guarda en las campañas del historial de Mailchimp el nombre de la lista y del segmento a los que se enviaron';

    public function handle(CurrentOrganization $current): int
    {
        $backup = new MailchimpBackup((string) $this->option('snapshot'));
        $organization = $this->organization();
        $dryRun = (bool) $this->option('dry-run');

        $sentTo = [];

        foreach ($backup->keys('campaigns') as $key) {
            if (! preg_match('#^campaigns/page-\d+$#', $key)) {
                continue;
            }

            foreach ((array) ($backup->get($key)['campaigns'] ?? []) as $mc) {
                $list = trim((string) data_get($mc, 'recipients.list_name', ''));

                if (isset($mc['id']) && $list !== '') {
                    $segment = trim(strip_tags(html_entity_decode((string) data_get($mc, 'recipients.segment_text', ''))));
                    $sentTo[(string) $mc['id']] = [
                        'audience' => mb_substr($list, 0, 150),
                        'segment' => $segment !== '' ? mb_substr((string) preg_replace('/\s+/', ' ', $segment), 0, 200) : null,
                        'tags' => [],
                    ];
                }
            }
        }

        if ($sentTo === []) {
            $this->error("El respaldo «{$backup->snapshot}» no tiene campañas. Ejecuta antes mailchimp:extract.");

            return self::FAILURE;
        }

        $updated = $current->runAs($organization, function () use ($sentTo, $dryRun) {
            $count = 0;

            Campaign::query()->where('is_historic', true)->whereNotNull('mailchimp_id')
                ->orderBy('id')
                ->each(function (Campaign $campaign) use ($sentTo, $dryRun, &$count) {
                    $to = $sentTo[(string) $campaign->mailchimp_id] ?? null;

                    if ($to === null || $campaign->sent_to == $to) { // == : jsonb does not keep the key order
                        return;
                    }

                    $count++;

                    if (! $dryRun) {
                        $campaign->forceFill(['sent_to' => $to])->saveQuietly();
                    }
                });

            return $count;
        });

        if (! $dryRun && $updated > 0) {
            Audit::record('mailchimp.history_audiences', 'Audiencias del historial de Mailchimp completadas', null, ['campaigns' => $updated], null, $organization->id);
        }

        $this->info(($dryRun ? 'Se actualizarían ' : 'Actualizadas ').$updated.' campañas del historial.');

        return self::SUCCESS;
    }
}
