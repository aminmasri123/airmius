<?php

namespace Tests\Feature;

use App\Models\ClubSepaBatch;
use App\Services\ClubMembershipImportService;
use App\Services\ClubSepaReturnImportService;
use App\Services\MarketplaceProductImportService;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class CsvImportBoundaryTest extends TestCase
{
    public static function delimiters(): array
    {
        return [[';'], [','], ["\t"]];
    }

    #[DataProvider('delimiters')]
    public function test_quoted_fields_remain_one_record_across_imports(string $delimiter): void
    {
        $file = tempnam(sys_get_temp_dir(), 'airmius-qa-csv-');
        $label = 'Club'.$delimiter.' "Test"';
        try {
            $values = ['"'.str_replace('"', '""', $label).'"', 'qa@example.test', '"Kit'.PHP_EOL.'A"'];
            file_put_contents($file, implode($delimiter, ['Name', 'E-Mail', 'Title']).PHP_EOL.implode($delimiter, $values));

            $people = app(ClubMembershipImportService::class)->readRows($file, 'csv');
            $this->assertCount(1, $people);
            $this->assertSame($label, $people[0]['name']);
            $this->assertSame('qa@example.test', $people[0]['email']);
            $products = app(MarketplaceProductImportService::class)->readRows($file, 'csv');
            $this->assertCount(1, $products);
            $this->assertSame('Kit'.PHP_EOL.'A', $products[0]['title']);
            $batch = new ClubSepaBatch;
            $batch->status = 'exported';
            $preview = app(ClubSepaReturnImportService::class)->columns($batch, $file);
            $this->assertCount(3, $preview['columns']);
            $this->assertSame(1, $preview['row_count']);
        } finally {
            unlink($file);
        }
    }
}
