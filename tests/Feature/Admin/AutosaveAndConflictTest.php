<?php

namespace Tests\Feature\Admin;

use App\Filament\Resources\BlogPosts\Pages\EditBlogPost;
use App\Models\AdminDraft;
use App\Models\BlogPost;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\Feature\Admin\Catalog\Concerns\ActsAsPanelUser;
use Tests\TestCase;

/**
 * admin.html › Otomatik Kaydetme and Oturum Süresi: a draft is kept apart
 * from the record, publishing stays out of it, a save clears it, and a
 * record somebody else saved meanwhile is not overwritten.
 */
class AutosaveAndConflictTest extends TestCase
{
    use ActsAsPanelUser, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->withoutVite();
    }

    public function test_a_draft_is_written_apart_from_the_record_without_publishing_fields(): void
    {
        $user = $this->actingAsAdmin();
        $post = BlogPost::factory()->create();
        $title = $post->translate('title', 'tr');

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['title' => ['tr' => 'Taslakta Yazılan Başlık', 'en' => ''], 'is_featured' => true])
            ->call('saveDraft')
            ->assertReturned(true);

        $draft = AdminDraft::query()->where('user_id', $user->getKey())->firstOrFail();

        $this->assertSame('Taslakta Yazılan Başlık', $draft->data['title']['tr']);
        $this->assertArrayNotHasKey('is_featured', $draft->data);
        $this->assertArrayNotHasKey('published_at', $draft->data);
        $this->assertSame($title, $post->refresh()->translate('title', 'tr'));
    }

    public function test_the_draft_comes_back_on_the_next_visit_and_a_save_clears_it(): void
    {
        $this->actingAsAdmin();
        $post = BlogPost::factory()->create();

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['title' => ['tr' => 'Yarım Kalan Başlık', 'en' => '']])
            ->call('saveDraft');

        Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->assertFormSet(['title' => ['tr' => 'Yarım Kalan Başlık', 'en' => '']])
            ->call('save')
            ->assertHasNoFormErrors();

        $this->assertSame(0, AdminDraft::query()->count());
        $this->assertSame('Yarım Kalan Başlık', $post->refresh()->translate('title', 'tr'));
    }

    public function test_a_record_saved_by_somebody_else_is_not_overwritten(): void
    {
        $this->actingAsAdmin();
        $post = BlogPost::factory()->create();

        $page = Livewire::test(EditBlogPost::class, ['record' => $post->getRouteKey()])
            ->fillForm(['title' => ['tr' => 'Benim Başlığım', 'en' => '']]);

        $this->travel(5)->seconds();
        $other = BlogPost::query()->findOrFail($post->getKey());
        $other->setTranslation('title', 'tr', 'Başkasının Başlığı');
        $other->save();

        $page->call('save')->assertActionMounted('resolveConflict');

        $this->assertSame('Başkasının Başlığı', $post->refresh()->translate('title', 'tr'));
        $this->assertNotEmpty($page->get('conflict'));

        $page->callMountedAction()->assertHasNoFormErrors();

        $this->assertSame('Benim Başlığım', $post->refresh()->translate('title', 'tr'));
    }

    public function test_the_panel_carries_the_session_warning_and_a_keep_alive_route(): void
    {
        $this->actingAsAdmin();

        $this->get('/admin')->assertOk()
            ->assertSee('Oturumunuz 2 Dakika Sonra Kapanacak')
            ->assertSee('Oturumu Uzat');

        $this->post(route('filament.admin.keep-alive'))->assertNoContent();
    }
}
