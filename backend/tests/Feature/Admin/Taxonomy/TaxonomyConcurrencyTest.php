<?php

namespace Tests\Feature\Admin\Taxonomy;

use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class TaxonomyConcurrencyTest extends TestCase
{
    public function test_unique_slugs_and_lifecycle_rows_serialize_on_independent_innodb_connections(): void
    {
        $primary = DB::connection();
        if ($primary->getDriverName() !== 'mariadb') {
            $this->markTestSkipped('Requires independent MariaDB InnoDB connections for unique-index and row-lock contention.');
        }
        $this->artisan('migrate', ['--force' => true])->assertSuccessful();
        config(['database.connections.taxonomy_contender' => $primary->getConfig()]);
        $second = DB::connection('taxonomy_contender');
        $second->statement('SET SESSION innodb_lock_wait_timeout=1');
        $this->assertNotSame($primary->getPdo(), $second->getPdo());
        try {
            foreach (['categories', 'tags'] as $table) {
                $row = ['slug' => 'concurrent-fixture', 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]
                    + ($table === 'categories' ? ['name_ar' => 'اختبار', 'name_en' => 'Fixture'] : ['name' => 'Fixture']);
                $id = $primary->transaction(function () use ($primary, $second, $table, $row) {
                    $id = $primary->table($table)->insertGetId($row);
                    try {
                        $second->table($table)->insert($row);
                        $this->fail('Unique insert did not wait.');
                    } catch (QueryException $e) {
                        $this->assertSame(1205, $e->errorInfo[1]);
                    }

                    return $id;
                });
                try {
                    $second->table($table)->insert($row);
                    $this->fail('Duplicate slug inserted.');
                } catch (QueryException $e) {
                    $this->assertSame(1062, $e->errorInfo[1]);
                }
                $primary->transaction(function () use ($primary, $second, $table, $id) {
                    $primary->table($table)->where('id', $id)->lockForUpdate()->first();
                    try {
                        $second->table($table)->where('id', $id)->update(['is_active' => false]);
                        $this->fail('Lifecycle update bypassed row lock.');
                    } catch (QueryException $e) {
                        $this->assertSame(1205, $e->errorInfo[1]);
                    }
                });
                $primary->table($table)->where('id', $id)->delete();
            }
        } finally {
            foreach (['categories', 'tags'] as $table) {
                $primary->table($table)->where('slug', 'concurrent-fixture')->delete();
            }
            DB::purge('taxonomy_contender');
        }
    }
}
