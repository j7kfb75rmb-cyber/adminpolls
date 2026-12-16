<?php

namespace Database\Seeders;

use App\Models\Category;
use Illuminate\Database\Seeder;

class CategorySeeder extends Seeder
{
    public function run(): void
    {
        foreach (SeedData::read('categories.json') as $item) {
            Category::create(['title' => $item['title']]);
        }
    }
}
