<?php

namespace App\Support;

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

class RouteAccessRestrictionState
{
    private const GROUP = 'route_access_restrictions';

    public function get(?int $rutaId): array
    {
        if (! $rutaId) {
            return $this->defaultState();
        }

        $record = DB::table('settings')
            ->where('group', self::GROUP)
            ->where('name', $this->nameForRoute($rutaId))
            ->first();

        if (! $record) {
            return $this->defaultState();
        }

        $payload = json_decode($record->payload, true);

        if (! is_array($payload)) {
            return $this->defaultState();
        }

        return array_merge($this->defaultState(), $payload);
    }

    public function enable(int $rutaId, int $startHour): void
    {
        $this->persist($rutaId, [
            'enabled' => true,
            'start_hour' => $startHour,
            'activated_at' => now()->toDateTimeString(),
        ]);
    }

    public function disable(int $rutaId): void
    {
        $this->persist($rutaId, $this->defaultState());
    }

    public function isEnabled(?int $rutaId): bool
    {
        return (bool) ($this->get($rutaId)['enabled'] ?? false);
    }

    public function getStartHourLabel(?int $rutaId): ?string
    {
        $startHour = $this->get($rutaId)['start_hour'] ?? null;

        return $startHour === null ? null : sprintf('%02d:00', (int) $startHour);
    }

    public function hasEndedForEndHour(?int $rutaId, ?int $endHour): bool
    {
        if ($endHour === null) {
            return false;
        }

        $state = $this->get($rutaId);

        if (! ($state['enabled'] ?? false) || empty($state['activated_at'])) {
            return true;
        }

        $activatedAt = Carbon::parse($state['activated_at']);
        $now = now();
        $startHour = (int) ($state['start_hour'] ?? $activatedAt->hour);

        if ($startHour <= $endHour) {
            return $now->toDateString() > $activatedAt->toDateString()
                || ($now->isSameDay($activatedAt) && $now->hour >= $endHour);
        }

        return $now->toDateString() > $activatedAt->toDateString()
            && $now->hour >= $endHour;
    }

    private function persist(int $rutaId, array $payload): void
    {
        $record = DB::table('settings')
            ->where('group', self::GROUP)
            ->where('name', $this->nameForRoute($rutaId))
            ->first();

        $data = [
            'group' => self::GROUP,
            'name' => $this->nameForRoute($rutaId),
            'locked' => false,
            'payload' => json_encode($payload),
            'updated_at' => now(),
        ];

        if ($record) {
            DB::table('settings')
                ->where('id', $record->id)
                ->update($data);

            return;
        }

        $data['created_at'] = now();

        DB::table('settings')->insert($data);
    }

    private function nameForRoute(int $rutaId): string
    {
        return 'ruta_' . $rutaId;
    }

    private function defaultState(): array
    {
        return [
            'enabled' => false,
            'start_hour' => null,
            'activated_at' => null,
        ];
    }
}
