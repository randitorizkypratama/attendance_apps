<?php

namespace App\Console\Commands;

use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

#[Signature('attendance:export-database {--path= : Path to write the SQL dump}')]
#[Description('Export the attendance database schema and data to a SQL file')]
class ExportAttendanceDatabase extends Command
{
    /**
     * Execute the console command.
     */
    public function handle(): int
    {
        $path = $this->option('path') ?: database_path('attendance.sql');
        $connection = DB::connection();
        $pdo = $connection->getPdo();

        $output = "-- Attendance App database export\n"
            .'-- Generated: '.now()->toDateTimeString()."\n\n"
            ."SET NAMES utf8mb4;\n"
            ."SET FOREIGN_KEY_CHECKS = 0;\n\n";

        foreach (['users', 'attendance'] as $table) {
            $createStatement = $connection->selectOne("SHOW CREATE TABLE `{$table}`");
            $createTable = (array) $createStatement;

            $output .= "DROP TABLE IF EXISTS `{$table}`;\n"
                .$createTable['Create Table'].";\n\n";

            foreach ($connection->table($table)->get() as $row) {
                $data = (array) $row;
                $columns = '`'.implode('`, `', array_keys($data)).'`';
                $values = array_map(
                    fn ($value): string => $value === null ? 'NULL' : $pdo->quote((string) $value),
                    $data,
                );

                $output .= "INSERT INTO `{$table}` ({$columns}) VALUES ("
                    .implode(', ', $values).");\n";
            }

            $output .= "\n";
        }

        $output .= "SET FOREIGN_KEY_CHECKS = 1;\n";

        File::ensureDirectoryExists(dirname($path));
        File::put($path, $output);

        $this->info("Exported attendance database to {$path}.");

        return self::SUCCESS;
    }
}
