<?php

use App\Enums\ContactStatus;
use App\Enums\FieldType;
use App\Enums\ImportStatus;
use App\Enums\Role;
use App\Enums\SuppressionReason;
use App\Models\Audience;
use App\Models\Contact;
use App\Models\ImportBatch;
use App\Models\MergeField;
use App\Models\Subscription;
use App\Services\Contacts\SuppressionService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

beforeEach(function () {
    Storage::fake('local');
    $this->admin = userWithRole(Role::Admin);
    actAsOrganization($this->admin->organization);
    $this->audience = Audience::factory()->create();
    MergeField::factory()->create(['key' => 'birthday', 'label' => 'Cumpleaños', 'type' => FieldType::Birthday]);
});

function uploadCsv(object $test, string $csv, string $name = 'contactos.csv'): ImportBatch
{
    $test->actingAs($test->admin)
        ->post(route('imports.store', $test->audience), ['file' => UploadedFile::fake()->createWithContent($name, $csv)])
        ->assertSessionHasNoErrors();

    return ImportBatch::query()->latest('id')->firstOrFail();
}

function startImport(object $test, ImportBatch $batch, array $options = []): ImportBatch
{
    $test->actingAs($test->admin)->post(route('imports.start', $batch), $options + [
        'mapping' => ['0' => 'email', '1' => 'first_name', '2' => 'phone', '3' => 'field:birthday', '4' => 'tags'],
        'status' => 'subscribed',
        'tags' => ['Importados'],
        'consent_confirmed' => true,
        'consent_detail' => 'Inscritos al congreso 2026',
    ])->assertSessionHasNoErrors()->assertRedirect(route('imports.show', $batch));

    return $batch->fresh();
}

it('imports, normalizes, deduplicates and reports every problem row', function () {
    $csv = "Correo;Nombre;Teléfono;Cumpleaños;Etiquetas\n"
        ." Ana@Example.COM ;Ana;5555 1234;31/03;Socios, VIP\n"
        ."ana@example.com;Ana repetida;;;\n"
        ."no-es-correo;Luis;;;\n"
        .";Sin correo;;;\n"
        ."beto@example.com;Beto;123;31/02;\n";

    $batch = startImport($this, uploadCsv($this, $csv));

    expect($batch->status)->toBe(ImportStatus::Completed)
        ->and($batch->total_rows)->toBe(5)
        ->and($batch->processed_rows)->toBe(5)
        ->and($batch->created_count)->toBe(2)
        ->and($batch->skipped_count)->toBe(1)
        ->and($batch->failed_count)->toBe(2);

    $ana = Contact::query()->where('email', 'ana@example.com')->sole();
    expect($ana->phone)->toBe('+50255551234')
        ->and($ana->fields['birthday'])->toBe('03-31')
        ->and($ana->tags->pluck('name')->sort()->values()->all())->toBe(['Importados', 'Socios', 'VIP']);

    $subscription = Subscription::query()->where('contact_id', $ana->id)->sole();
    expect($subscription->status)->toBe(ContactStatus::Subscribed)
        ->and($subscription->consent_source)->toBe('import')
        ->and($subscription->consent_detail)->toContain('Inscritos al congreso 2026')->toContain('contactos.csv');

    // Beto is imported, but his invalid phone and impossible birthday are dropped with warnings.
    $beto = Contact::query()->where('email', 'beto@example.com')->sole();
    expect($beto->phone)->toBeNull()->and($beto->fields)->not->toHaveKey('birthday');

    expect($batch->rows()->where('outcome', 'warning')->count())->toBe(2)
        ->and($batch->rows()->where('outcome', 'failed')->pluck('reason')->all())->toContain('Falta el correo electrónico.');

    // The uploaded file (personal data) is deleted after processing.
    Storage::disk('local')->assertMissing($batch->file_path);
});

it('never subscribes suppressed addresses nor reactivates unsubscribed ones', function () {
    app(SuppressionService::class)->suppress('rebote@example.com', SuppressionReason::HardBounce);

    $baja = Contact::factory()->create(['email' => 'baja@example.com']);
    Subscription::create(['audience_id' => $this->audience->id, 'contact_id' => $baja->id, 'status' => ContactStatus::Unsubscribed]);

    $csv = "email,nombre,tel,cumple,tags\nrebote@example.com,R,,,\nbaja@example.com,B,,,\nnueva@example.com,N,,,\n";
    $batch = startImport($this, uploadCsv($this, $csv));

    expect(Subscription::query()->with('contact')->get()->mapWithKeys(fn ($s) => [$s->contact->email => $s->status->value])->all())
        ->toBe([
            'baja@example.com' => 'unsubscribed',
            'rebote@example.com' => 'cleaned',
            'nueva@example.com' => 'subscribed',
        ]);

    expect($batch->skipped_count)->toBe(2)->and($batch->created_count)->toBe(1);
});

it('requires an explicit consent statement to import subscribed contacts', function () {
    $batch = uploadCsv($this, "email\nx@example.com\n");

    $this->actingAs($this->admin)->post(route('imports.start', $batch), [
        'mapping' => ['0' => 'email'],
        'status' => 'subscribed',
    ])->assertSessionHasErrors(['consent_confirmed', 'consent_detail']);

    expect($batch->fresh()->status)->toBe(ImportStatus::Uploaded);
});

it('requires exactly one email column', function () {
    $batch = uploadCsv($this, "a,b\nx@example.com,y@example.com\n");

    $this->actingAs($this->admin)->post(route('imports.start', $batch), [
        'mapping' => ['0' => 'email', '1' => 'email'],
        'status' => 'non_subscribed',
    ])->assertSessionHasErrors('mapping');
});

it('leaves contacts already in the database untouched and out of other audiences', function () {
    $existing = Contact::factory()->create(['email' => 'ana@example.com', 'first_name' => 'Ana', 'last_name' => 'López']);
    $other = Audience::factory()->create();
    Subscription::create(['audience_id' => $other->id, 'contact_id' => $existing->id, 'status' => ContactStatus::Subscribed, 'consent_source' => 'form', 'consent_at' => now()->subYear()]);

    $csv = "email,nombre,tel,cumple,tags\nana@example.com,Anita,,15/08,VIP\nnueva@example.com,Nueva,,,\n";
    $batch = startImport($this, uploadCsv($this, $csv));

    $existing->refresh();
    expect($existing->first_name)->toBe('Ana')
        ->and($existing->fields)->not->toHaveKey('birthday')
        ->and($existing->tags()->count())->toBe(0)
        ->and($existing->subscriptions()->pluck('audience_id')->all())->toBe([$other->id])
        ->and(Subscription::query()->where('audience_id', $this->audience->id)->count())->toBe(1)
        ->and($batch->created_count)->toBe(1)
        ->and($batch->updated_count)->toBe(0)
        ->and($batch->skipped_count)->toBe(1);

    expect($this->actingAs($this->admin)->get(route('imports.report', $batch))->streamedContent())
        ->toContain('Ya existía en la base de datos');
});

it('shows in the report the audiences where each skipped contact is now', function () {
    $existing = Contact::factory()->create(['email' => 'ana@example.com']);
    $other = Audience::factory()->create(['name' => 'Guatemala']);
    Subscription::create(['audience_id' => $other->id, 'contact_id' => $existing->id, 'status' => ContactStatus::Subscribed]);

    $batch = startImport($this, uploadCsv($this, "email,nombre,tel,cumple,tags\nana@example.com,Ana,,,\nnueva@example.com,Nueva,,,\nnueva@example.com,Otra,,,\n"));

    $this->actingAs($this->admin)->get(route('imports.show', $batch))
        ->assertInertia(fn ($page) => $page
            ->where('issues.0.email', 'ana@example.com')
            ->where('issues.0.audiences', [['id' => $other->id, 'name' => 'Guatemala', 'status_label' => ContactStatus::Subscribed->label(), 'current' => false]])
            ->where('issues.1.audiences', null));
});

it('imports contacts whose only audiences were deleted as if they were new', function () {
    $orphan = Contact::factory()->create(['email' => 'huerfano@example.com', 'first_name' => 'Antes']);
    $gone = Audience::factory()->create();
    Subscription::create(['audience_id' => $gone->id, 'contact_id' => $orphan->id, 'status' => ContactStatus::NonSubscribed]);
    $gone->delete();

    $batch = startImport($this, uploadCsv($this, "email,nombre,tel,cumple,tags\nhuerfano@example.com,Ahora,,,\n"));

    $subscription = Subscription::query()->where('audience_id', $this->audience->id)->where('contact_id', $orphan->id)->sole();
    expect($batch->created_count)->toBe(1)
        ->and($batch->skipped_count)->toBe(0)
        ->and($subscription->status)->toBe(ContactStatus::Subscribed)
        ->and($subscription->consent_detail)->toContain('Inscritos al congreso 2026')
        ->and($orphan->fresh()->first_name)->toBe('Ahora')
        ->and($orphan->fresh()->tags->pluck('name')->all())->toBe(['Importados']);
});

it('restores deleted contacts as new ones', function () {
    $deleted = Contact::factory()->create(['email' => 'vuelve@example.com', 'first_name' => 'Antes']);
    $deleted->delete();

    $batch = startImport($this, uploadCsv($this, "email,nombre,tel,cumple,tags\nvuelve@example.com,Vuelve,,,\n"));

    expect(Contact::query()->where('email', 'vuelve@example.com')->sole()->first_name)->toBe('Vuelve')
        ->and($batch->created_count)->toBe(1);
});

it('imports a list of unsubscribes into the suppression list', function () {
    $batch = uploadCsv($this, "email\nfuera@example.com\n");

    $this->actingAs($this->admin)->post(route('imports.start', $batch), [
        'mapping' => ['0' => 'email'],
        'status' => 'unsubscribed',
    ])->assertSessionHasNoErrors();

    expect(app(SuppressionService::class)->isSuppressed('fuera@example.com', $this->audience->id))->toBeTrue();
});

it('still applies a list of unsubscribes to contacts already in the database', function () {
    $existing = Contact::factory()->create(['email' => 'socio@example.com']);
    Subscription::create(['audience_id' => $this->audience->id, 'contact_id' => $existing->id, 'status' => ContactStatus::Subscribed]);
    $batch = uploadCsv($this, "email\nsocio@example.com\n");

    $this->actingAs($this->admin)->post(route('imports.start', $batch), [
        'mapping' => ['0' => 'email'],
        'status' => 'unsubscribed',
    ])->assertSessionHasNoErrors();

    expect(app(SuppressionService::class)->isSuppressed('socio@example.com', $this->audience->id))->toBeTrue()
        ->and($batch->fresh()->skipped_count)->toBe(0);
});

it('reads Latin-1 CSV files exported by Excel', function () {
    $csv = mb_convert_encoding("correo;nombre\nmaria@example.com;María Peñate\n", 'Windows-1252', 'UTF-8');
    $batch = uploadCsv($this, $csv);

    $this->actingAs($this->admin)->post(route('imports.start', $batch), [
        'mapping' => ['0' => 'email', '1' => 'first_name'],
        'status' => 'non_subscribed',
    ]);

    expect(Contact::query()->where('email', 'maria@example.com')->value('first_name'))->toBe('María Peñate');
});

it('suggests a column mapping from Spanish and Mailchimp headers', function () {
    $batch = uploadCsv($this, "Email Address,First Name,Apellidos,Teléfono,Cumpleaños,Otra\nx@example.com,X,Y,,,\n");

    $this->actingAs($this->admin)->get(route('imports.map', $batch))
        ->assertInertia(fn ($page) => $page->where('suggested', ['email', 'first_name', 'last_name', 'phone', 'field:birthday', 'ignore']));
});

it('recognizes Google Workspace headers with notes and tells custom twins apart', function () {
    MergeField::query()->create(['key' => 'correo_electronico', 'label' => 'Correo Electronico', 'type' => FieldType::Text, 'position' => 9]);
    $batch = uploadCsv($this, "First Name [Required],Last Name [Required],Email Address [Required],Status [READ ONLY]\nAllan,Flores\t,aflores@example.org,Active\n");

    $this->actingAs($this->admin)->get(route('imports.map', $batch))
        ->assertInertia(fn ($page) => $page->where('suggested', ['first_name', 'last_name', 'email', 'ignore'])
            ->where('targets', fn ($targets) => collect($targets)->contains('label', 'Correo Electronico (campo personalizado, no es el «Correo electrónico» del contacto)')));

    startImport($this, $batch, ['mapping' => ['0' => 'first_name', '1' => 'last_name', '2' => 'email', '3' => 'ignore']]);
    expect(Contact::query()->where('email', 'aflores@example.org')->first())->first_name->toBe('Allan')->last_name->toBe('Flores');
});

it('produces a downloadable error report escaping spreadsheet formulas', function () {
    $batch = startImport($this, uploadCsv($this, "email,nombre,tel,cumple,tags\n=HYPERLINK(\"http://x\"),Mal,,,\n"));

    $content = $this->actingAs($this->admin)->get(route('imports.report', $batch))->assertOk()->streamedContent();

    expect($content)->toContain('Correo inválido')->toContain("'=hyperlink");
});

it('imports Excel files keeping columns aligned when a middle cell is empty', function () {
    $path = tempnam(sys_get_temp_dir(), 'xlsx').'.xlsx';
    $writer = new Writer;
    $writer->openToFile($path);
    $writer->addRow(Row::fromValues(['Correo', 'Nombre', 'Apellido']));
    $writer->addRow(Row::fromValues(['sin-nombre@example.com', null, 'Pérez']));
    $writer->addRow(Row::fromValues(['con-fecha@example.com', 'Luz', 'Ramos']));
    $writer->close();

    $this->actingAs($this->admin)
        ->post(route('imports.store', $this->audience), ['file' => new UploadedFile($path, 'contactos.xlsx', null, null, true)])
        ->assertSessionHasNoErrors();
    $batch = ImportBatch::query()->latest('id')->firstOrFail();

    $this->actingAs($this->admin)->post(route('imports.start', $batch), [
        'mapping' => ['0' => 'email', '1' => 'first_name', '2' => 'last_name'],
        'status' => 'non_subscribed',
    ])->assertSessionHasNoErrors();

    $contact = Contact::query()->where('email', 'sin-nombre@example.com')->sole();
    expect($contact->first_name)->toBeNull()
        ->and($contact->last_name)->toBe('Pérez')
        ->and($batch->fresh()->created_count)->toBe(2);
});
