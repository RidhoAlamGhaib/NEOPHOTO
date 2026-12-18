<?php

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    config([
        'services.frames.folder_id' => 'ROOTFOLDER123',
        'services.frames.api_key' => 'test-key',
        'services.frames.new_days' => 14,
    ]);

    // Drive sub-folders are named after products.type.
    DB::table('products')->insert([
        ['name' => 'Standar 2 Lembar', 'type' => '101', 'price' => '35000'],
        ['name' => 'High Angle', 'type' => '104', 'price' => '45000'],
        ['name' => 'YearBook', 'type' => '104', 'price' => '45000'],
        ['name' => 'Extra Print', 'type' => 'addon', 'price' => '10000'],
    ]);
});

function driveFake(?object $state = null): void
{
    $recent = now()->subDays(2)->toIso8601String();
    $old = now()->subDays(60)->toIso8601String();

    Http::fake(function ($request) use ($recent, $old, $state) {
        if ($state && $state->down) {
            return Http::response(['error' => ['message' => 'backend error']], 500);
        }
        parse_str((string) parse_url($request->url(), PHP_URL_QUERY), $query);
        $files = match (true) {
            str_contains($query['q'] ?? '', "'ROOTFOLDER123'") => [
                ['id' => 'FOLDERNATAL01', 'name' => 'natal_2026', 'mimeType' => 'application/vnd.google-apps.folder', 'createdTime' => $old],
                ['id' => 'FOLDER1040001', 'name' => '104', 'mimeType' => 'application/vnd.google-apps.folder', 'createdTime' => $old],
                ['id' => 'FOLDER1010001', 'name' => '101', 'mimeType' => 'application/vnd.google-apps.folder', 'createdTime' => $old],
                ['id' => 'FOLDERARSIP01', 'name' => '_arsip', 'mimeType' => 'application/vnd.google-apps.folder', 'createdTime' => $old],
                ['id' => 'FILELOOSE0001', 'name' => 'bebas.png', 'mimeType' => 'image/png', 'createdTime' => $old],
            ],
            str_contains($query['q'] ?? '', "'FOLDER1040001'") => [
                ['id' => 'FILEKADO00001', 'name' => 'kado-biru.png', 'mimeType' => 'image/png', 'createdTime' => $old],
                ['id' => 'FILESANTA0001', 'name' => 'santa-merah.png', 'mimeType' => 'image/png', 'createdTime' => $recent],
                ['id' => 'FILENOTE00001', 'name' => 'catatan.txt', 'mimeType' => 'text/plain', 'createdTime' => $recent],
            ],
            str_contains($query['q'] ?? '', "'FOLDER1010001'") => [
                ['id' => 'FILEPUTIH0001', 'name' => 'putih_polos.png', 'mimeType' => 'image/png', 'createdTime' => $old],
                ['id' => 'FILESALINAN01', 'name' => 'Salinan ART BLUE_4 CUT BASIC', 'mimeType' => 'image/png', 'createdTime' => $old],
                ['id' => 'FILEPDFNAMA01', 'name' => 'brosur.png', 'mimeType' => 'application/pdf', 'createdTime' => $old],
            ],
            str_contains($query['q'] ?? '', "'FOLDERNATAL01'") => [
                ['id' => 'FILEPOHON0001', 'name' => 'pohon.png', 'mimeType' => 'image/png', 'createdTime' => $old],
            ],
            default => [
                ['id' => 'FILEHIDDEN001', 'name' => 'rahasia.png', 'mimeType' => 'image/png', 'createdTime' => $old],
            ],
        };

        return Http::response(['files' => $files]);
    });
}

test('the frame catalog shows one section per drive folder, titled with the product names', function () {
    driveFake();

    $this->get(route('frames'))
        ->assertOk()
        ->assertSeeText('6 frame siap dipakai')
        ->assertSeeTextInOrder(['Standar 2 Lembar', 'Putih polos', 'High Angle · YearBook', 'Santa merah', 'Kado biru', 'Natal 2026', 'Pohon', 'Lainnya', 'Bebas'])
        ->assertSeeText('BARU')
        ->assertSee('https://lh3.googleusercontent.com/d/FILESANTA0001=w480', false)
        ->assertSee('https://drive.google.com/thumbnail?id=FILESANTA0001&amp;sz=w480', false)
        ->assertDontSeeText('Extra Print')
        ->assertDontSeeText('Catatan')
        ->assertDontSeeText('Rahasia');
});

test('the file type from Drive decides what is a frame, not the file name', function () {
    driveFake();

    $this->get(route('frames'))
        ->assertOk()
        ->assertSee('https://lh3.googleusercontent.com/d/FILESALINAN01=w480', false)
        ->assertDontSee('FILEPDFNAMA01', false);
});

test('inactive products are left out of the section title', function () {
    Schema::table('products', fn (Blueprint $table) => $table->string('Status')->nullable());
    DB::table('products')->where('name', 'YearBook')->update(['Status' => 'inactive']);
    DB::table('products')->where('name', 'High Angle')->update(['Status' => 'Active']);
    driveFake();

    $this->get(route('frames'))
        ->assertOk()
        ->assertSeeText('High Angle')
        ->assertDontSeeText('YearBook');
});

test('a folder whose type has no product left falls back to the folder name', function () {
    DB::table('products')->where('type', '101')->delete();
    driveFake();

    $this->get(route('frames'))
        ->assertOk()
        ->assertSeeTextInOrder(['High Angle · YearBook', '101', 'Natal 2026']);
});

test('the newest frame comes first and only new frames get the badge', function () {
    driveFake();

    $html = $this->get(route('frames'))->getContent();

    expect(strpos($html, 'Santa merah'))->toBeLessThan(strpos($html, 'Kado biru'))
        ->and(substr_count($html, '<span class="badge-new">BARU</span>'))->toBe(1);
});

test('the drive list is cached between visits', function () {
    driveFake();

    $this->get(route('frames'))->assertOk();
    $this->get(route('frames'))->assertOk();

    Http::assertSentCount(4);
});

test('the catalog shows a friendly notice when drive is not set up or fails', function () {
    config(['services.frames.api_key' => '']);

    $this->get(route('frames'))
        ->assertOk()
        ->assertSeeText('Katalog frame sedang diperbarui');

    config(['services.frames.api_key' => 'test-key']);
    Http::fake(fn () => Http::response(['error' => ['message' => 'API key not valid']], 400));

    $this->get(route('frames'))
        ->assertOk()
        ->assertSeeText('Katalog frame sedang diperbarui');
});

test('an old list is shown at once and drive trouble never empties the page', function () {
    driveFake();
    $this->get(route('frames'))->assertOk()->assertSeeText('Santa merah');

    // Past the fresh time and Drive now failing: the visitor still gets the list at once.
    $this->travel(30)->minutes();
    Http::fake(fn () => Http::response(['error' => ['message' => 'backend error']], 500));

    $this->get(route('frames'))
        ->assertOk()
        ->assertSeeText('Santa merah')
        ->assertDontSeeText('Katalog frame sedang diperbarui');
    $this->get(route('frames'))->assertOk()->assertSeeText('Santa merah');
});

test('a failed first try is not kept as an empty catalog', function () {
    $state = (object) ['down' => true];
    driveFake($state);
    $this->get(route('frames'))->assertOk()->assertSeeText('Katalog frame sedang diperbarui');

    // Within a minute: no new Drive call, the visitor does not wait.
    $this->get(route('frames'))->assertOk();
    Http::assertSentCount(1);

    $this->travel(2)->minutes();
    $state->down = false;
    $this->get(route('frames'))->assertOk()->assertSeeText('Santa merah');
});

test('the dashboard check page explains what is wrong', function (callable $fake, string $expect) {
    $this->actingAs(App\Models\User::factory()->create(['outlet' => 'admin']));
    $fake();

    $this->get(route('frames.check'))->assertOk()->assertSeeText($expect);
})->with([
    'not set' => [fn () => config(['services.frames.api_key' => '']), 'Isi FRAMES_DRIVE_FOLDER_ID'],
    'referrer key' => [fn () => Http::fake(fn () => Http::response(['error' => [
        'message' => 'Requests from referer <empty> are blocked.']], 403)), 'Application restrictions'],
    'api off' => [fn () => Http::fake(fn () => Http::response(['error' => [
        'message' => 'Google Drive API has not been used in project 123 before or it is disabled.']], 403)), 'Enable'],
    'no network' => [fn () => Http::fake(['*' => Http::failedConnection()]), 'www.googleapis.com'],
    'private folder' => [fn () => Http::fake(fn () => Http::response(['files' => []])), 'belum dibagikan ke publik'],
]);

test('a working check refreshes the catalog right away', function () {
    $this->actingAs(App\Models\User::factory()->create(['outlet' => 'admin']));
    $state = (object) ['down' => true];
    driveFake($state);
    $this->get(route('frames'))->assertSeeText('Katalog frame sedang diperbarui');

    $state->down = false;
    $this->get(route('frames.check'))->assertOk()->assertSeeText('Beres')->assertSeeText('6 frame');
    $this->get(route('frames'))->assertSeeText('Santa merah');
});

test('outlet staff cannot open the check page', function () {
    $this->actingAs(App\Models\User::factory()->create(['outlet' => 'Neo Soho']));

    $this->get(route('frames.check'))->assertRedirect('/login');
});
