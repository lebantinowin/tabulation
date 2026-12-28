<?php

namespace Tests\Feature;

use App\Models\Contestant;
use App\Models\Event;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class ContestantPhotoTest extends TestCase
{
    use RefreshDatabase;

    private array $data;

    protected function setUp(): void
    {
        parent::setUp();
        config(['app.key' => 'base64:'.base64_encode(str_repeat('a', 32))]);
        Storage::fake('public');
        $this->actingAs(User::factory()->create(['role' => 'superadmin', 'is_active' => true]));
        $event = Event::create(['name' => 'Photo test', 'date' => '2026-12-04']);
        $this->data = [
            'name' => 'Photo test entry', 'event_id' => $event->id, 'number' => 1,
            'category' => 'Open', 'description' => 'Keep these details',
        ];
    }

    public function test_oversized_photo_redirects_with_a_size_error_and_keeps_the_form_fields(): void
    {
        $url = route('contestants.create', ['event_id' => $this->data['event_id']]);
        $photo = UploadedFile::fake()->image('large.jpg')->size(61440);
        $this->from($url)->post(route('contestants.store'), $this->data + ['image' => $photo])
            ->assertRedirect($url)
            ->assertSessionHasErrors(['image' => 'This photo exceeds 2 MB. Choose a smaller file or select it again and wait for resizing to finish.']);
        foreach ($this->data as $field => $value) {
            $this->assertEquals($value, session()->getOldInput($field));
        }
        $this->assertDatabaseCount('contestants', 0);
        Storage::disk('public')->assertDirectoryEmpty('contestants');
    }

    public function test_failed_or_empty_replacement_leaves_the_current_photo_in_place(): void
    {
        $disk = Storage::disk('public');
        $this->post(route('contestants.store'), $this->data + ['image' => UploadedFile::fake()->image('profile.jpg')])
            ->assertSessionHas('success');
        $contestant = Contestant::sole();
        $original = $contestant->image;
        $disk->assertExists($original);
        $url = route('contestants.update', $contestant);
        $edit = route('contestants.edit', $contestant);
        $failed = new UploadedFile('', 'big.jpg', 'image/jpeg', UPLOAD_ERR_INI_SIZE, true);
        $this->from($edit)->put($url, $this->data + ['image' => $failed])
            ->assertRedirect($edit)
            ->assertSessionHasErrors(['image' => 'The photo could not be uploaded. Try a JPG, PNG or WebP photo under 2 MB.']);
        $this->put($url, $this->data + ['image' => UploadedFile::fake()->createWithContent('bad.jpg', 'not an image')])
            ->assertSessionHasErrors('image');
        $this->put($url, $this->data + ['image' => null])->assertSessionHas('success');
        $this->assertSame($original, $contestant->fresh()->image);
        $disk->assertExists($original);
        $this->put($url, $this->data + ['image' => UploadedFile::fake()->image('replacement.png')])
            ->assertSessionHas('success');
        $disk->assertMissing($original);
        $disk->assertExists($contestant->fresh()->image);
    }

    public function test_photo_shared_between_rounds_survives_an_edit_and_a_failed_save(): void
    {
        $disk = Storage::disk('public');
        $disk->put('contestants/original.jpg', 'original');
        $contestant = Contestant::create($this->data + ['image' => 'contestants/original.jpg']);
        $child = Event::create(['name' => 'Final', 'parent_id' => $contestant->event_id, 'date' => '2026-12-05']);
        $child->contestants()->save($contestant->replicate());
        $url = route('contestants.update', $contestant);
        $this->put($url, $this->data + ['image' => UploadedFile::fake()->image('second.jpg')])->assertSessionHas('success');
        $disk->assertExists('contestants/original.jpg');
        $current = $contestant->fresh()->image;
        $contestant->event->forceFill(['results_locked' => true])->save();
        $this->put($url, $this->data + ['image' => UploadedFile::fake()->image('third.jpg')])->assertStatus(423);
        $disk->assertExists($current);
        $this->assertCount(2, $disk->files('contestants'));
    }

    public function test_oversized_posts_get_a_small_413_response_without_the_debug_page(): void
    {
        config(['app.debug' => true]);
        $limit = ini_parse_quantity(ini_get('post_max_size'));
        if ($limit <= 0) {
            $this->markTestSkipped('This PHP configuration has unlimited POST size.');
        }
        $this->withServerVariables(['CONTENT_LENGTH' => $limit + 1, 'CONTENT_TYPE' => 'multipart/form-data']);
        $response = $this->post(route('contestants.store'));
        $response->assertStatus(413)->assertSee('Upload too large')->assertDontSee('Stack trace');
        $this->assertLessThan(4096, strlen($response->getContent()));
        $this->withHeaders(['Accept' => 'application/json'])->post(route('contestants.store'))
            ->assertStatus(413)->assertJsonStructure(['message']);
    }
}
