<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Http\Requests\UpdateSettingsRequest;
use App\Http\Resources\DocumentSequenceResource;
use App\Models\BusinessSetting;
use App\Models\DocumentSequence;
use App\Support\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Gate;

class SettingsController extends Controller
{
    /**
     * @var array<int, string>
     */
    private const ALLOWED_SETTING_KEYS = [
        'business.name',
        'business.currency',
        'business.timezone',
    ];

    public function show(): JsonResponse
    {
        Gate::authorize('settings.view');

        $flat = BusinessSetting::query()
            ->orderBy('group')
            ->orderBy('key')
            ->get()
            ->mapWithKeys(fn (BusinessSetting $setting) => [$setting->key => $setting->value])
            ->all();

        $sequences = DocumentSequence::query()->orderBy('document_type')->get();

        return response()->json([
            'settings' => $this->nestSettings($flat),
            'document_sequences' => DocumentSequenceResource::collection($sequences),
        ]);
    }

    public function update(UpdateSettingsRequest $request): JsonResponse
    {
        Gate::authorize('settings.manage');

        $oldSettings = BusinessSetting::query()->pluck('value', 'key')->all();
        $oldSequences = DocumentSequence::query()->get()->keyBy('document_type')->map->toArray()->all();

        $settingsInput = $request->input('settings', []);
        $flat = $this->flattenSettings($settingsInput);

        foreach ($flat as $key => $value) {
            if (! in_array($key, self::ALLOWED_SETTING_KEYS, true)) {
                continue;
            }

            BusinessSetting::query()->updateOrCreate(
                ['key' => $key],
                ['value' => $value, 'group' => explode('.', $key, 2)[0]]
            );
        }

        foreach ($request->input('document_sequences', []) as $sequenceInput) {
            $type = $sequenceInput['document_type'];
            $sequence = DocumentSequence::query()->firstWhere('document_type', $type);
            if (! $sequence) {
                continue;
            }

            $sequence->fill(collect($sequenceInput)->except('document_type')->all());
            $sequence->save();
        }

        $newSettings = BusinessSetting::query()->pluck('value', 'key')->all();
        $newSequences = DocumentSequence::query()->get()->keyBy('document_type')->map->toArray()->all();

        AuditLogger::log('settings.updated', null, [
            'settings' => $oldSettings,
            'document_sequences' => $oldSequences,
        ], [
            'settings' => $newSettings,
            'document_sequences' => $newSequences,
        ]);

        return $this->show();
    }

    /**
     * @param  array<string, mixed>  $settings
     * @return array<string, mixed>
     */
    private function flattenSettings(array $settings): array
    {
        $flat = [];
        foreach ($settings as $group => $values) {
            if (is_array($values)) {
                foreach ($values as $key => $value) {
                    $flat[$group.'.'.$key] = $value;
                }
            } else {
                $flat[$group] = $values;
            }
        }

        return $flat;
    }

    /**
     * @param  array<string, mixed>  $flat
     * @return array<string, mixed>
     */
    private function nestSettings(array $flat): array
    {
        $nested = [];
        foreach ($flat as $key => $value) {
            $parts = explode('.', $key, 2);
            if (count($parts) === 2) {
                $nested[$parts[0]][$parts[1]] = $value;
            } else {
                $nested[$key] = $value;
            }
        }

        return $nested;
    }
}
