<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Tests\Feature;

use Asignua\FilamentRedirects\Models\Redirect;
use Asignua\FilamentRedirects\Redirects;
use Asignua\FilamentRedirects\Resources\Redirects\Pages\ListRedirects;
use Asignua\FilamentRedirects\Support\Keys;
use Asignua\FilamentRedirects\Tests\TestCase;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Livewire\Livewire;
use Workbench\App\Models\Page;
use Workbench\App\Models\Post;
use Workbench\App\Models\User;

/**
 * Destinations keyed by a UUID (Page) next to integer ones (Post). The suite runs twice (integer user keys, and
 * UUID user keys with FILAMENT_REDIRECTS_TEST_USER_KEY=uuid), so every test here holds for both.
 */
class UuidKeysTest extends TestCase
{
    public function test_a_redirect_can_lead_to_a_record_with_a_uuid_key(): void
    {
        $this->assertContains(Schema::getColumnType((string) config('filament-redirects.tables.redirects', 'redirects'), 'entity_id'), ['varchar', 'string']);

        $page = Page::query()->create(['slug' => 'new']);
        $explicit = Redirects::create('old', 'new', entity: $page);

        $this->assertSame($page->getKey(), $explicit->refresh()->entity_id);
        $this->assertTrue($page->is($explicit->entity));

        Redirects::entityUsing(fn (string $language, string $path): ?Page => Page::query()->where('slug', $path)->first());
        $found = Redirects::create('old2', 'new');

        $this->assertTrue($page->is($found->refresh()->entity));
        $this->assertTrue($page->is(Redirect::query()->with('entity')->findOrFail($found->getKey())->entity));
    }

    public function test_the_binding_is_copied_when_a_chain_is_flattened(): void
    {
        $page = Page::query()->create(['slug' => 'c']);
        $a = Redirects::create('a', 'b');
        Redirects::create('b', 'c', entity: $page);

        $a->refresh();
        $this->assertSame('c', $a->to_path);
        $this->assertSame($page->getKey(), $a->entity_id);
        $this->assertTrue($page->is($a->entity));
    }

    public function test_an_integer_key_still_reads_back_as_an_int(): void
    {
        $post = Post::query()->create(['slug' => 'new']);

        $this->assertSame($post->getKey(), Redirects::create('old', 'new', entity: $post)->refresh()->entity_id);
    }

    public function test_the_list_shows_uuid_and_integer_destinations(): void
    {
        $this->actingAs($this->admin());

        if (User::usesUuidKeys()) {
            $this->assertIsString(User::query()->firstOrFail()->getKey());
        }

        $page = Page::query()->create(['slug' => 'p']);
        $post = Post::query()->create(['slug' => 'q']);
        $first = Redirects::create('x', 'p', entity: $page);
        $second = Redirects::create('y', 'q', entity: $post);

        Livewire::test(ListRedirects::class)
            ->assertCanSeeTableRecords([$first, $second])
            ->assertTableColumnStateSet('entity_type', 'Page #'.$page->getKey(), $first)
            ->assertTableColumnStateSet('entity_type', 'Post #'.$post->getKey(), $second);
    }

    public function test_keys(): void
    {
        $this->assertSame(42, Keys::normalize('42'));
        $this->assertSame('007', Keys::normalize('007'));
        $this->assertSame('01J9Z7Y8X6W5V4T3S2R1Q0P9N8', Keys::normalize('01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertNull(Keys::normalize(''));
        $this->assertNull(Keys::normalize(0));
        $this->assertTrue(Keys::same(42, '42'));
        $this->assertSame('42', Keys::column(42));
        $this->assertNull(Keys::column(null));
    }

    public function test_the_upgrade_migration_turns_an_old_table_into_string_keys(): void
    {
        config(['filament-redirects.tables.redirects' => 'legacy_redirects']);

        // The entity columns as 1.1 created them.
        Schema::create('legacy_redirects', function (Blueprint $table): void {
            $table->id();
            $table->string('old_path', 191);
            $table->nullableMorphs('entity');
        });
        DB::table('legacy_redirects')->insert(['old_path' => 'a', 'entity_type' => Post::class, 'entity_id' => 42]);

        $upgrade = include __DIR__.'/../../database/migrations/change_entity_id_to_string_on_redirects_table.php.stub';
        $upgrade->up();
        $upgrade->up();

        $this->assertContains(Schema::getColumnType('legacy_redirects', 'entity_id'), ['varchar', 'string']);
        $this->assertContains(['entity_type', 'entity_id'], array_map(fn (array $index): array => $index['columns'], Schema::getIndexes('legacy_redirects')));
        $this->assertSame(42, Redirect::query()->firstOrFail()->entity_id);
    }
}
