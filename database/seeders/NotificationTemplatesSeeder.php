<?php

namespace Database\Seeders;

use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;
use App\Services\StudentNotificationTemplateCatalog;
use Illuminate\Support\Facades\DB;

class NotificationTemplatesSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $rows = [];
        foreach (StudentNotificationTemplateCatalog::definitions() as $type => $definition) {
            $tags = array_unique(array_merge(
                $definition['tags'] ?? [],
                $definition['email_tags'] ?? []
            ));

            $rows[] = [
                'type' => $type,
                'body' => $definition['body_default'] ?? '',
                'available_tags' => implode(', ', array_map(
                    static fn (string $tag): string => '{'.$tag.'}',
                    $tags
                )),
                'created_at' => now(),
                'updated_at' => now(),
            ];
        }

        DB::table('notification_templates')->insertOrIgnore($rows);
    }
}
