<?php

declare(strict_types=1);

namespace Asignua\FilamentRedirects\Tests\Feature;

use Asignua\FilamentRedirects\Models\Redirect;
use Asignua\FilamentRedirects\Redirects;
use Asignua\FilamentRedirects\Relations\StringKeyMorphMany;
use Asignua\FilamentRedirects\Resources\Redirects\Pages\ListRedirects;
use Asignua\FilamentRedirects\Support\Keys;
use Asignua\FilamentRedirects\Tests\TestCase;
use Illuminate\Database\Eloquent\Model;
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
        $this->assertSame(0, Keys::normalize('0'));
        $this->assertSame('007', Keys::normalize('007'));
        $this->assertSame('000123', Keys::normalize('000123'));
        $this->assertSame(PHP_INT_MAX, Keys::normalize((string) PHP_INT_MAX));
        $this->assertSame('9223372036854775808', Keys::normalize('9223372036854775808'));
        $this->assertSame('01J9Z7Y8X6W5V4T3S2R1Q0P9N8', Keys::normalize('01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertNull(Keys::normalize(''));
        $this->assertNull(Keys::normalize(['x']));
        $this->assertNull(Keys::normalize(-5));
        $this->assertSame('-5', Keys::normalize('-5'));
        $this->assertSame(42, Keys::normalize(' 42 '));
        $this->assertTrue(Keys::same(42, '42'));
        $this->assertSame('42', Keys::column(42));
        $this->assertNull(Keys::column(null));
    }

    public function test_model_aware_keys(): void
    {
        // A 19-digit key of an integer model.
        $this->assertSame(PHP_INT_MAX, Keys::forModel(Post::class, (string) PHP_INT_MAX));
        $this->assertSame(42, Keys::forModel(Post::class, '42'));
        $this->assertNull(Keys::forModel(Post::class, '000123'));
        $this->assertNull(Keys::forModel(Post::class, '9223372036854775808'));
        $this->assertNull(Keys::forModel(Post::class, 'abc'));
        $this->assertNull(Keys::forModel(Post::class, ['x']));

        // A string key is never turned into an int.
        $this->assertSame('000123', Keys::forModel(Code::class, '000123'));
        $this->assertSame('42', Keys::forModel(Code::class, '42'));
        $this->assertSame('42', Keys::forModel(Code::class, 42));
        $this->assertNull(Keys::forModel(Code::class, str_repeat('a', 65)));
        $this->assertNull(Keys::forModel(Code::class, new \stdClass));

        // Trimmed; a negative number is no key of an integer model.
        $this->assertSame(42, Keys::forModel(Post::class, ' 42 '));
        $this->assertNull(Keys::forModel(Post::class, -5));
        $this->assertNull(Keys::forModel(Post::class, '-5'));
        $this->assertSame('000123', Keys::forModel(Code::class, ' 000123 '));

        // A HasUuids / HasUlids key takes only a UUID / ULID, in lower case (a hand-typed upper-case UUID matches what
        // PostgreSQL hands back; HasUlids writes lower case).
        $uuid = '0195f8a0-7a3b-7c1e-9f00-0123456789ab';
        $this->assertSame($uuid, Keys::forModel(Page::class, ' '.strtoupper($uuid).' '));
        $this->assertNull(Keys::forModel(Page::class, '42'));
        $this->assertNull(Keys::forModel(Page::class, 42));
        $this->assertNull(Keys::forModel(Page::class, '01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertSame('01j9z7y8x6w5v4t3s2r1q0p9n8', Keys::forModel(UlidCode::class, '01J9Z7Y8X6W5V4T3S2R1Q0P9N8'));
        $this->assertNull(Keys::forModel(UlidCode::class, $uuid));
    }

    public function test_host_relations_bind_keys_of_the_host_model_type(): void
    {
        Schema::create('codes', function (Blueprint $table): void {
            $table->string('code', 20)->primary();
            $table->timestamps();
        });
        $post = PostWithRedirects::query()->create(['slug' => 'p']);
        $page = PageWithRedirects::query()->create(['slug' => 'q']);
        $code = Code::query()->create(['code' => '42']);
        Redirects::create('a', 'p', entity: $post);
        Redirects::create('b', 'q', entity: $page);
        Redirects::create('c', 'r', entity: $code);

        // Lazy: the integer key is bound as a string.
        $this->assertContains((string) $post->getKey(), $post->redirects()->getBindings());
        $this->assertNotContains($post->getKey(), $post->redirects()->getBindings());
        $this->assertCount(1, $post->redirects);
        $this->assertCount(1, $page->redirects);

        // Eager: whereIn with string bindings, not whereIntegerInRaw.
        DB::enableQueryLog();
        $posts = PostWithRedirects::query()->with('redirects')->get();
        $eager = collect(DB::getQueryLog())->last();
        DB::disableQueryLog();
        $this->assertCount(1, $posts->firstOrFail()->redirects);
        $this->assertContains((string) $post->getKey(), $eager['bindings']);
        $this->assertCount(1, PageWithRedirects::query()->with('redirects')->firstOrFail()->redirects);
        $this->assertSame(1, PostWithRedirects::query()->withCount('redirects')->firstOrFail()->redirects_count);
        $this->assertSame(1, PageWithRedirects::query()->whereHas('redirects')->count());

        // Back to the record, lazy and eager: "42" of a string-keyed record is bound as "42" (ModelKeyMorphTo).
        $this->assertSame(42, Redirect::query()->where('old_path', 'c')->firstOrFail()->entity_id);
        $this->assertContains('42', Redirect::query()->where('old_path', 'c')->firstOrFail()->entity()->getBindings());

        foreach (Redirect::query()->get() as $redirect) {
            $this->assertNotNull($redirect->entity);
        }

        $this->assertCount(3, Redirect::query()->with('entity')->get()->filter(fn (Redirect $redirect): bool => $redirect->entity !== null));

        // The inverse existence query, per record type.
        $this->assertSame(1, Redirect::query()->whereHasMorph('entity', [PostWithRedirects::class])->count());
        $this->assertSame(1, Redirect::query()->whereHasMorph('entity', [PageWithRedirects::class], fn ($query) => $query->whereKey($page->getKey()))->count());
        $this->assertSame(1, Redirect::query()->whereHasMorph('entity', [Code::class])->count());
    }

    public function test_inverse_existence_queries_compare_the_record_key_as_text_on_postgres(): void
    {
        // SQL only, nothing connects: PostgreSQL compares neither varchar with bigint nor varchar with uuid.
        config(['database.connections.pgsql_sql' => ['driver' => 'pgsql', 'host' => '127.0.0.1', 'database' => 'x', 'username' => 'x', 'password' => '', 'prefix' => '']]);
        $table = (new Redirect)->getTable();

        foreach ([PostWithRedirects::class, PageWithRedirects::class] as $class) {
            $sql = Redirect::on('pgsql_sql')->whereHasMorph('entity', [$class])->toSql();
            $this->assertStringContainsString('cast("'.$table.'"."entity_id" as varchar) = cast("'.(new $class)->getTable().'"."id" as varchar)', $sql, $class);
        }

        // Other databases convert on their own.
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->assertStringNotContainsString('cast(', Redirect::query()->whereHasMorph('entity', [PostWithRedirects::class])->toSql());
        }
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

/**
 * A string key that is neither a UUID nor a ULID.
 */
class Code extends Model
{
    public $incrementing = false;

    protected $table = 'codes';

    protected $primaryKey = 'code';

    protected $keyType = 'string';

    protected $guarded = [];
}

/**
 * A host relation as the README shows it.
 */
class PostWithRedirects extends Post
{
    protected $table = 'posts';

    /**
     * @return StringKeyMorphMany<Redirect, $this>
     */
    public function redirects(): StringKeyMorphMany
    {
        $instance = $this->newRelatedInstance(Redirect::class);

        return new StringKeyMorphMany($instance->newQuery(), $this, $instance->qualifyColumn('entity_type'), $instance->qualifyColumn('entity_id'), $this->getKeyName());
    }

    public function getMorphClass(): string
    {
        return Post::class;
    }
}

class PageWithRedirects extends Page
{
    protected $table = 'pages';

    /**
     * @return StringKeyMorphMany<Redirect, $this>
     */
    public function redirects(): StringKeyMorphMany
    {
        $instance = $this->newRelatedInstance(Redirect::class);

        return new StringKeyMorphMany($instance->newQuery(), $this, $instance->qualifyColumn('entity_type'), $instance->qualifyColumn('entity_id'), $this->getKeyName());
    }

    public function getMorphClass(): string
    {
        return Page::class;
    }
}

class UlidCode extends Model
{
    use \Illuminate\Database\Eloquent\Concerns\HasUlids;
}
