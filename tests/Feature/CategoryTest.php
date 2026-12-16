<?php

namespace Tests\Feature;

use App\Models\Category;
use App\Models\Poll;
use App\Models\User;
use Database\Seeders\UserSeeder;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CategoryTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;
    private User $analyst;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed(UserSeeder::class);
        $this->admin = User::where('login', 'admin')->firstOrFail();
        $this->analyst = User::where('login', 'analyst')->firstOrFail();
    }

    private function makePoll(Category $category): Poll
    {
        return Poll::create([
            'category_id' => $category->id,
            'title' => 'Тестовый опрос',
            'description' => 'Описание',
        ]);
    }

    public function test_guest_is_redirected_to_login(): void
    {
        $this->get(route('admin.categories.index'))->assertRedirect(route('admin.login'));
        $this->post(route('admin.categories.store'), ['title' => 'Спорт'])
            ->assertRedirect(route('admin.login'));
    }

    public function test_admin_can_create_category_and_sees_success_message(): void
    {
        $this->actingAs($this->admin)
            ->post(route('admin.categories.store'), ['title' => '  Спорт  '])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Категория успешно создана.');

        $this->assertDatabaseHas('categories', ['title' => 'Спорт', 'title_normalized' => 'спорт']);
    }

    public function test_title_validation_rules(): void
    {
        $this->actingAs($this->admin);

        $this->post(route('admin.categories.store'), ['title' => ''])->assertSessionHasErrors('title');
        $this->post(route('admin.categories.store'), ['title' => 'ab'])->assertSessionHasErrors('title');
        $this->post(route('admin.categories.store'), ['title' => str_repeat('я', 256)])
            ->assertSessionHasErrors('title');
        $this->post(route('admin.categories.store'), ['title' => str_repeat('я', 255)])
            ->assertSessionDoesntHaveErrors();

        $this->assertSame(1, Category::count());
    }

    public function test_title_must_be_unique_ignoring_case_and_edge_spaces(): void
    {
        Category::create(['title' => 'Спорт']);

        $this->actingAs($this->admin)
            ->post(route('admin.categories.store'), ['title' => ' спорт '])
            ->assertSessionHasErrors(['title' => 'Категория с таким названием уже существует.']);

        $this->assertSame(1, Category::count());
    }

    public function test_category_can_be_saved_with_its_own_title_on_update(): void
    {
        $category = Category::create(['title' => 'Спорт']);

        $this->actingAs($this->admin)
            ->put(route('admin.categories.update', $category), ['title' => 'СПОРТ'])
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Категория успешно обновлена.');

        $this->assertDatabaseHas('categories', ['id' => $category->id, 'title' => 'СПОРТ']);
    }

    public function test_list_counts_polls_without_deleted_ones(): void
    {
        $category = Category::create(['title' => 'Образование']);
        $this->makePoll($category);
        $this->makePoll($category);
        $this->makePoll($category)->delete();   // мягко удалённый не считается

        $this->actingAs($this->admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertViewHas('categories', fn ($page) => $page->items()[0]->polls_count === 2);
    }

    public function test_list_query_count_does_not_depend_on_number_of_categories(): void
    {
        $first = Category::create(['title' => 'Первая']);
        $this->makePoll($first);

        $queriesWithOne = $this->countIndexQueries();

        foreach (range(1, 9) as $i) {
            $category = Category::create(['title' => "Категория $i"]);
            $this->makePoll($category);
            $this->makePoll($category);
        }

        $this->assertSame($queriesWithOne, $this->countIndexQueries());
    }

    private function countIndexQueries(): int
    {
        DB::flushQueryLog();
        DB::enableQueryLog();

        $this->actingAs($this->admin)->get(route('admin.categories.index'))->assertOk();

        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    }

    public function test_admin_can_delete_empty_category(): void
    {
        $category = Category::create(['title' => 'Питание']);

        $this->actingAs($this->admin)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('success', 'Категория успешно удалена.');

        $this->assertDatabaseMissing('categories', ['id' => $category->id]);
    }

    public function test_category_with_polls_including_deleted_cannot_be_deleted(): void
    {
        $category = Category::create(['title' => 'Образование']);
        $this->makePoll($category)->delete();   // в категории только удалённый опрос

        $this->actingAs($this->admin)
            ->delete(route('admin.categories.destroy', $category))
            ->assertRedirect(route('admin.categories.index'))
            ->assertSessionHas('error', fn ($message) => str_contains($message, 'в ней 1 опрос'));

        $this->assertDatabaseHas('categories', ['id' => $category->id]);
    }

    public function test_database_restricts_deleting_category_with_polls(): void
    {
        $category = Category::create(['title' => 'Образование']);
        $this->makePoll($category);

        $this->expectException(QueryException::class);

        // в обход приложения: ON DELETE RESTRICT должен сработать на уровне БД
        DB::table('categories')->where('id', $category->id)->delete();
    }

    public function test_analyst_gets_403_on_every_changing_route(): void
    {
        $category = Category::create(['title' => 'Спорт']);
        $this->actingAs($this->analyst);

        $this->get(route('admin.categories.create'))->assertForbidden();
        $this->post(route('admin.categories.store'), ['title' => 'Новая'])->assertForbidden();
        $this->get(route('admin.categories.edit', $category))->assertForbidden();
        $this->put(route('admin.categories.update', $category), ['title' => 'Другая'])->assertForbidden();
        $this->delete(route('admin.categories.destroy', $category))->assertForbidden();

        $this->assertDatabaseMissing('categories', ['title' => 'Новая']);
        $this->assertDatabaseHas('categories', ['id' => $category->id, 'title' => 'Спорт']);
    }

    public function test_analyst_can_view_list_but_has_no_management_buttons(): void
    {
        Category::create(['title' => 'Спорт']);

        $this->actingAs($this->analyst)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertSee('Спорт')
            ->assertDontSee('Добавить категорию')
            ->assertDontSee('Удалить');
    }

    public function test_category_title_is_escaped_in_list(): void
    {
        Category::create(['title' => '<script>alert(1)</script>']);

        $this->actingAs($this->admin)
            ->get(route('admin.categories.index'))
            ->assertOk()
            ->assertDontSee('<script>alert(1)</script>', false)
            ->assertSee('&lt;script&gt;alert(1)&lt;/script&gt;', false);
    }
}
