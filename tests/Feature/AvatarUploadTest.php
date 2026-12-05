<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class AvatarUploadTest extends TestCase
{
    use RefreshDatabase;

    private const PHP_PAYLOAD = '<?php system($_GET["cmd"]); ?>';

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
    }

    public function test_php_file_renamed_to_jpg_is_rejected(): void
    {
        $user = User::factory()->create();
        $fake = UploadedFile::fake()->createWithContent('avatar.jpg', self::PHP_PAYLOAD);

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $fake])
            ->assertSessionHasErrors('avatar');

        $this->assertNull($user->fresh()->avatar_path);
        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_php_file_with_spoofed_image_content_type_is_rejected(): void
    {
        // The browser-supplied Content-Type is attacker controlled and must be ignored.
        $user = User::factory()->create();
        $fake = UploadedFile::fake()
            ->createWithContent('avatar.jpg', self::PHP_PAYLOAD)
            ->mimeType('image/jpeg');

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $fake])
            ->assertSessionHasErrors('avatar');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_real_image_with_php_extension_is_rejected(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->image('shell.php', 64, 64),
            ])
            ->assertSessionHasErrors('avatar');

        $this->assertSame([], Storage::disk('local')->allFiles());
    }

    public function test_svg_is_rejected(): void
    {
        $user = User::factory()->create();
        $svg = UploadedFile::fake()->createWithContent(
            'avatar.jpg',
            '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(document.cookie)</script></svg>'
        );

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $svg])
            ->assertSessionHasErrors('avatar');
    }

    public function test_polyglot_jpeg_with_embedded_php_is_neutralised(): void
    {
        // A REAL, valid JPEG that also carries PHP code, both in a JPEG comment
        // segment and appended after the end of the image. It passes every
        // "is this an image?" check, so it must be neutralised by re-encoding.
        $user = User::factory()->create();
        $polyglot = UploadedFile::fake()->createWithContent('avatar.jpg', $this->polyglotJpeg());

        $this->assertNotFalse(getimagesize($polyglot->getRealPath()), 'fixture must be a valid image');
        $this->assertStringContainsString('<?php', file_get_contents($polyglot->getRealPath()));

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), ['avatar' => $polyglot])
            ->assertSessionHasNoErrors()
            ->assertRedirect(route('profile.show'));

        $path = $user->fresh()->avatar_path;
        $this->assertNotNull($path);

        // Server-chosen name on the private disk; the client file name is never used.
        $this->assertMatchesRegularExpression('#^avatars/[0-9a-f-]{36}\.jpg$#', $path);
        Storage::disk('local')->assertExists($path);

        $stored = Storage::disk('local')->get($path);
        $this->assertStringNotContainsString('<?php', $stored);
        $this->assertStringNotContainsString('system(', $stored);
        $this->assertSame('image/jpeg', getimagesizefromstring($stored)['mime']);
    }

    public function test_valid_png_is_reencoded_resized_and_served_safely(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->post(route('profile.avatar.update'), [
                'avatar' => UploadedFile::fake()->image('me.png', 1200, 800),
            ])
            ->assertSessionHasNoErrors();

        $path = $user->fresh()->avatar_path;
        [$width, $height, $type] = getimagesizefromstring(Storage::disk('local')->get($path));
        $this->assertSame(IMAGETYPE_JPEG, $type);
        $this->assertSame(512, max($width, $height));

        $response = $this->actingAs($user)->get(route('profile.avatar'));
        $response->assertOk();
        $response->assertHeader('Content-Type', 'image/jpeg');
        $response->assertHeader('X-Content-Type-Options', 'nosniff');
    }

    public function test_replacing_avatar_deletes_the_old_file(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->post(route('profile.avatar.update'), [
            'avatar' => UploadedFile::fake()->image('one.jpg', 100, 100),
        ]);
        $first = $user->fresh()->avatar_path;

        $this->actingAs($user)->post(route('profile.avatar.update'), [
            'avatar' => UploadedFile::fake()->image('two.jpg', 100, 100),
        ]);

        Storage::disk('local')->assertMissing($first);
        $this->assertCount(1, Storage::disk('local')->allFiles());
    }

    public function test_guest_cannot_upload(): void
    {
        $this->post(route('profile.avatar.update'), [
            'avatar' => UploadedFile::fake()->image('me.jpg'),
        ])->assertRedirect(route('login'));
    }

    private function polyglotJpeg(): string
    {
        $img = imagecreatetruecolor(64, 64);
        imagefill($img, 0, 0, imagecolorallocate($img, 200, 80, 20));
        ob_start();
        imagejpeg($img);
        $jpeg = ob_get_clean();
        imagedestroy($img);

        // Insert a COM (0xFFFE) segment right after the SOI marker (0xFFD8).
        $comment = self::PHP_PAYLOAD;
        $segment = "\xFF\xFE".pack('n', strlen($comment) + 2).$comment;

        return substr($jpeg, 0, 2).$segment.substr($jpeg, 2).self::PHP_PAYLOAD;
    }
}
