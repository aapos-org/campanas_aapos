<?php

use App\Enums\Role;
use App\Services\Campaigns\CampaignRenderer;
use App\Services\Campaigns\InlineImages;
use App\Services\Campaigns\PreSendChecklist;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Campaigns\CampaignTestHelpers;

// A valid 1×1 PNG.
const TINY_PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';

beforeEach(function () {
    Storage::fake('public');
    $this->editor = userWithRole(Role::Editor);
    $this->org = $this->editor->organization;
    actAsOrganization($this->org);
    ['campaign' => $this->campaign] = CampaignTestHelpers::campaignWithSubscribers($this->org, 1);
    $this->campaign->update(['editor' => 'visual']);
});

function storedImageUrl(): string
{
    return '/storage/'.InlineImages::DIRECTORY.'/'.hash('sha256', base64_decode(TINY_PNG)).'.png';
}

it('hosts images embedded in base64 when the content is saved', function () {
    $dataUri = 'data:image/png;base64,'.TINY_PNG;

    $this->actingAs($this->editor)->putJson(route('campaigns.content.update', $this->campaign), [
        'html' => '<html><body><img src="'.$dataUri.'" alt="Logo"><p>Hola</p></body></html>',
        'mjml' => '<mjml><mj-body><mj-image src="'.$dataUri.'" /></mj-body></mjml>',
        'design' => ['pages' => [['component' => ['attributes' => ['src' => $dataUri]]]]],
    ])->assertOk();

    $campaign = $this->campaign->fresh();
    $url = storedImageUrl();

    expect($campaign->html)->toContain('src="'.$url.'"')->not->toContain('data:image')
        ->and($campaign->mjml)->toContain($url)->not->toContain('data:image')
        ->and($campaign->design['pages'][0]['component']['attributes']['src'])->toBe($url)
        ->and(Storage::disk('public')->files(InlineImages::DIRECTORY))->toHaveCount(1);
});

it('links embedded images when sending content saved before they were hosted', function () {
    $this->campaign->forceFill(['html' => '<html><body><img src="data:image/png;base64,'.TINY_PNG.'"><p>Hola</p></body></html>'])->saveQuietly();

    $email = app(CampaignRenderer::class)->render($this->campaign->fresh(), $this->org, null, null, null);

    expect($email->html)->toContain('src="'.rtrim((string) config('app.url'), '/').storedImageUrl().'"')->not->toContain('data:image');
});

it('sends uploaded images with the current public address, even if saved with another one', function () {
    config(['app.url' => 'https://campanas.amigosproobras.org']);
    $name = InlineImages::DIRECTORY.'/'.hash('sha256', base64_decode(TINY_PNG)).'.png';
    Storage::disk('public')->put($name, base64_decode(TINY_PNG));
    $missing = InlineImages::DIRECTORY.'/'.str_repeat('a', 64).'.png';

    $this->campaign->forceFill(['html' => '<html><body>'
        .'<img src="/storage/'.$name.'">'
        .'<img src="http://localhost:8080/storage/'.$name.'">'
        .'<img src="https://viejo.trycloudflare.com/storage/'.$name.'">'
        .'<img src="https://otro-sitio.com/storage/'.$missing.'">'
        .'<p>Hola</p></body></html>'])->saveQuietly();

    $html = app(CampaignRenderer::class)->render($this->campaign->fresh(), $this->org, null, null, null)->html;

    expect(substr_count($html, 'src="https://campanas.amigosproobras.org/storage/'.$name.'"'))->toBe(3)
        ->and($html)->not->toContain('localhost:8080')->not->toContain('trycloudflare')
        ->and($html)->toContain('https://otro-sitio.com/storage/'.$missing);
});

it('leaves alone what is not a real image', function () {
    $fake = 'data:image/png;base64,'.base64_encode('<svg onload="x()">');

    expect(app(InlineImages::class)->extract('<img src="'.$fake.'">'))->toContain($fake)
        ->and(Storage::disk('public')->allFiles())->toBeEmpty();
});

it('uploads images from the visual editor', function () {
    $this->actingAs($this->editor)->post(route('email-images.store'), [
        'files' => [UploadedFile::fake()->createWithContent('logo.png', base64_decode(TINY_PNG))],
    ], ['Accept' => 'application/json'])
        ->assertOk()
        ->assertJsonPath('data.0.src', storedImageUrl())
        ->assertJsonPath('data.0.name', 'logo.png');

    $this->actingAs($this->editor)->post(route('email-images.store'), [
        'files' => [UploadedFile::fake()->createWithContent('falsa.png', 'no soy una imagen')],
    ], ['Accept' => 'application/json'])->assertUnprocessable();

    $this->actingAs(userWithRole(Role::Viewer, $this->org))->post(route('email-images.store'), [
        'files' => [UploadedFile::fake()->createWithContent('logo.png', base64_decode(TINY_PNG))],
    ], ['Accept' => 'application/json'])->assertForbidden();
});

it('warns before sending when the app address is not public', function (string $url, string $status) {
    config(['app.url' => $url]);

    $check = collect(app(PreSendChecklist::class)->run($this->campaign->fresh(), $this->org))->firstWhere('key', 'public_url');

    expect($check['status'])->toBe($status);
})->with([
    'localhost' => ['http://localhost:8080', 'warning'],
    'private IP' => ['http://192.168.1.20', 'warning'],
    'dev domain' => ['https://campanas.test', 'warning'],
    'public domain' => ['https://campanas.amigosproobras.org', 'ok'],
]);
