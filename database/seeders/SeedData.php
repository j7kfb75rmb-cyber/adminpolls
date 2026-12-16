<?php

namespace Database\Seeders;

class SeedData
{
    public static function read(string $file): array
    {
        $raw = file_get_contents(database_path('seeders/data/'.$file));
        $raw = preg_replace('/^\xEF\xBB\xBF/', '', $raw);   // на случай BOM

        return json_decode($raw, true, 512, JSON_THROW_ON_ERROR);
    }
}
