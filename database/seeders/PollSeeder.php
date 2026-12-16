<?php

namespace Database\Seeders;

use App\Enums\PollStatus;
use App\Models\Category;
use App\Models\Poll;
use Carbon\Carbon;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class PollSeeder extends Seeder
{
    public function run(): void
    {
        $categories = Category::pluck('id', 'title');

        DB::transaction(function () use ($categories) {
            foreach (SeedData::read('polls.json') as $item) {
                $poll = new Poll([
                    'category_id' => $categories[$item['category']],
                    'title' => $item['title'],
                    'description' => $item['description'],
                    'starts_at' => $item['starts_at'] ? Carbon::parse($item['starts_at']) : null,
                    'ends_at' => $item['ends_at'] ? Carbon::parse($item['ends_at']) : null,
                ]);
                $poll->status = PollStatus::from($item['status']);   // status вне fillable
                $poll->save();

                foreach ($item['questions'] as $i => $q) {
                    $question = $poll->questions()->create([
                        'type' => $q['type'],
                        'text' => $q['text'],
                        'is_required' => $q['required'],
                        'position' => $i + 1,
                        'min_choices' => $q['min_choices'] ?? null,
                        'max_choices' => $q['max_choices'] ?? null,
                        'scale_max' => $q['scale_max'] ?? null,
                    ]);

                    foreach ($q['options'] ?? [] as $j => $text) {
                        $question->options()->create(['text' => $text, 'position' => $j + 1]);
                    }
                }
            }
        });
    }
}
