<?php

namespace App\Domain\Settings\Services;

use App\Domain\Settings\Data\UpdatePlatformSettingsData;
use App\Domain\Settings\SettingsCatalog;
use App\Enums\PlatformPermission;
use App\Models\PlatformSetting;
use App\Models\PlatformSettingAudit;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use InvalidArgumentException;

final class PlatformSettingsService
{
    private function cacheKey(string $section): string
    {
        return 'saas:platform_settings:v1:' . $section;
    }

    public function section(string $section): array
    {
        if (!in_array($section, SettingsCatalog::SECTIONS, true)) {
            throw new InvalidArgumentException('Unknown settings section.');
        }

        return Cache::remember($this->cacheKey($section), 300, function () use ($section): array {
            $row = PlatformSetting::query()->where('section', $section)->firstOrFail();
            return $row->payload;
        });
    }

    public function all(): array
    {
        $result = [];
        foreach (SettingsCatalog::SECTIONS as $section) {
            $result[$section] = $this->section($section);
        }
        return $result;
    }

    public function updateAll(array $input, User $actor): array
    {
        Gate::forUser($actor)->authorize(PlatformPermission::ManageSettings->ability());

        $data = UpdatePlatformSettingsData::fromArray($input)->sections;
        $changed = [];

        DB::transaction(function () use ($data, $actor, &$changed): void {
            foreach (SettingsCatalog::SECTIONS as $section) {
                // All rows exist from the migration. Stable lock order avoids deadlocks.
                $row = PlatformSetting::query()
                    ->where('section', $section)
                    ->lockForUpdate()
                    ->firstOrFail();

                $before = $row->payload;
                $after = $data[$section];

                if (self::canonicalize($before) === self::canonicalize($after)) {
                    continue;
                }
                $row->payload = $after;
                $row->updated_by = $actor->getKey();
                $row->save();

                PlatformSettingAudit::query()->create([
                    'platform_setting_id' => $row->getKey(),
                    'section' => $section,
                    'actor_id' => $actor->getKey(),
                    'before_values' => $before,
                    'after_values' => $after,
                    'created_at' => now(),
                ]);
                $changed[] = $section;
            }
        }, attempts: 3);

        // Cache is invalidated only after commit to prevent rolled-back values leaking.
        foreach (array_unique($changed) as $section) {
            Cache::forget($this->cacheKey($section));
        }

        return $this->all();
    }


    /**
     * Normalize JSON objects for strict comparison.
     *
     * Object key order is irrelevant.
     * Indexed array order and value types are preserved.
     */
    private static function canonicalize(mixed $value): mixed
    {
        if (!is_array($value)) {
            return $value;
        }

        if (!array_is_list($value)) {
            ksort($value, SORT_STRING);
        }

        foreach ($value as $key => $item) {
            $value[$key] = self::canonicalize($item);
        }

        return $value;
    }

}
