<?php

use Illuminate\Support\Facades\Route;
use Pterodactyl\Models\Server;

// Blueprint mounts under /extensions/prmorganizer
Route::middleware(['web', 'auth'])->group(function () {
    Route::get('/api/map', function () {
        $user = auth()->user();
        if (!$user) {
            return response()->json(['error' => 'unauthenticated'], 401);
        }

        $q = Server::query()
            ->select(['servers.uuid', 'servers.uuidShort', 'servers.name', 'servers.egg_id', 'eggs.name as egg_name'])
            ->leftJoin('eggs', 'eggs.id', '=', 'servers.egg_id');

        if (!$user->root_admin) {
            $ids = $user->accessibleServers()->pluck('id')->all();
            $q->whereIn('servers.id', $ids ?: [-1]);
        }

        $rows = $q->orderBy('eggs.name')->orderBy('servers.name')->get();
        $servers = [];
        $eggs = [];

        foreach ($rows as $row) {
            $eggId = (int) ($row->egg_id ?? 0);
            $eggName = trim((string) ($row->egg_name ?? '')) ?: ('Egg #' . $eggId);
            $ident = (string) ($row->uuidShort ?? substr((string) $row->uuid, 0, 8));
            $entry = [
                'uuid' => (string) $row->uuid,
                'id' => $ident,
                'name' => (string) $row->name,
                'egg_id' => $eggId,
                'egg' => $eggName,
            ];
            $servers[$ident] = $entry;
            $servers[(string) $row->uuid] = $entry;
            if (!isset($eggs[$eggId])) {
                $eggs[$eggId] = ['id' => $eggId, 'name' => $eggName, 'count' => 0];
            }
            $eggs[$eggId]['count']++;
        }

        return response()->json([
            'servers' => $servers,
            'eggs' => array_values($eggs),
        ]);
    });
});
