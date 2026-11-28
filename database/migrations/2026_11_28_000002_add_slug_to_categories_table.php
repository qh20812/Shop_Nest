<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->string('slug', 191)->nullable()->unique();
        });

        $used = [];

        DB::table('categories')
            ->orderBy('category_id')
            ->get(['category_id', 'name'])
            ->each(function (object $category) use (&$used) {
                $name = $this->localizedName($category->name);
                $base = Str::slug($name);

                if ($base === '') {
                    $base = 'danh-muc-'.$category->category_id;
                }

                $slug = $base;
                $suffix = 2;

                while (isset($used[$slug])) {
                    $slug = $base.'-'.$suffix;
                    $suffix++;
                }

                $used[$slug] = true;

                DB::table('categories')
                    ->where('category_id', $category->category_id)
                    ->update(['slug' => $slug]);
            });
    }

    public function down(): void
    {
        Schema::table('categories', function (Blueprint $table) {
            $table->dropUnique(['slug']);
            $table->dropColumn('slug');
        });
    }

    private function localizedName(?string $name): string
    {
        if ($name === null || $name === '') {
            return '';
        }

        $decoded = json_decode($name, true);

        if (! is_array($decoded)) {
            return $name;
        }

        $value = $decoded['vi'] ?? $decoded['en'] ?? reset($decoded) ?? '';

        return is_string($value) ? $value : '';
    }
};
