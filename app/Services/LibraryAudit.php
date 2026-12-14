<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

class LibraryAudit
{
    public function record(?int $actor, string $action, string $entity, int $id, array $details = []): void
    {
        DB::table('audit_entries')->insert([
            'actor_id' => $actor, 'action' => $action, 'entity' => $entity, 'entity_id' => $id,
            'details' => json_encode($details, JSON_THROW_ON_ERROR), 'created_at' => now(),
        ]);
    }
}
