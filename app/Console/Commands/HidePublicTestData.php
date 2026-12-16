<?php

namespace App\Console\Commands;

use Database\Seeders\MarketplaceDemoSeeder;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

class HidePublicTestData extends Command
{
    protected $signature = 'airmius:hide-public-test-data {--apply=* : Reviewed table/id pairs from preview}';

    protected $description = 'Preview public QA records or unlist explicitly selected matches';

    public function handle(): int
    {
        $requested = array_unique($this->option('apply'));
        $matches = DB::transaction(function () use ($requested) {
            $matches = [];
            foreach ($this->candidates((bool) $requested) as [$table, $id, $title, $changes]) {
                $key = "$table/$id";
                $matches[$key] = [$table, $id, $changes];
                if (! $requested) {
                    $this->line("$key  $title");
                }
            }

            if (array_diff($requested, array_keys($matches))) {
                return false;
            }

            foreach ($requested as $key) {
                [$table, $id, $changes] = $matches[$key];
                DB::table($table)->where('id', $id)->update($changes + ['updated_at' => now()]);
            }

            return count($matches);
        });

        if ($matches === false) {
            $this->error('Selection no longer matches. No changes made.');

            return self::FAILURE;
        }

        if ($requested) {
            Cache::forget('public-discovery:cities:v1');
            Cache::forget('public:sitemap:v7:'.sha1(url('/')));
            $this->info('Unlisted: '.count($requested));
        } else {
            $this->info("Preview: $matches. No changes made.");
        }

        return self::SUCCESS;
    }

    private function candidates(bool $lock): \Generator
    {
        // Snapshot of the public QA entries on 2026-12-13. Never match by keyword.
        foreach ([
            ['clubs', 'name', [26 => 'Verein Test', 27 => 'Verein test 2'], ['is_listed' => true], ['is_listed' => false]],
            ['events', 'title', [147 => 'T25-15 testserie', 148 => 'T25-15 testserie', 151 => 'Test  Sportler test 11.12.26'], ['visibility' => 'public', 'status' => 'scheduled'], ['visibility' => 'private']],
            ['blog_posts', 'title', [3 => 'Test 33-10 Artikel löschen Sport treiben'], ['status' => 'published'], ['status' => 'draft']],
        ] as [$table, $column, $titles, $conditions, $changes]) {
            $query = DB::table($table)->whereIn('id', array_keys($titles))->where($conditions);
            foreach ($query->when($lock, fn ($q) => $q->lockForUpdate())->get() as $row) {
                if ($row->$column === $titles[$row->id]) {
                    yield [$table, $row->id, $row->$column, $changes];
                }
            }
        }

        $products = [];
        foreach (MarketplaceDemoSeeder::products() as $title => $attributes) {
            $products[$title] = $attributes;
            $products[strtr($title, ['ß' => 'ss', 'ü' => 'ue', 'ö' => 'oe', 'ä' => 'ae'])] = $attributes;
        }

        $query = DB::table('marketplace_products')->whereNull('user_id')->whereNull('club_id')
            ->whereNull('learning_course_id')->where('status', 'published')->whereIn('title', array_keys($products));
        foreach ($query->when($lock, fn ($q) => $q->lockForUpdate())->get() as $row) {
            $demo = $products[$row->title] ?? null;
            if ($demo && $row->category === $demo['category'] && (int) $row->price_cents === $demo['price_cents']
                && str_ends_with($row->description ?? '', strstr($demo['description'], ' Diese '))) {
                yield ['marketplace_products', $row->id, $row->title, ['status' => 'draft']];
            }
        }
    }
}
