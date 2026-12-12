<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\BusinessSetting;
use App\Support\AuditLogger;
use App\Support\JournalService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;

class AccountingController extends Controller
{
    public function __construct(private readonly JournalService $journals) {}

    public function periodStatus(): JsonResponse
    {
        Gate::authorize('accounting.view');
        $closedThrough = BusinessSetting::query()->where('key', 'accounting.period_closed_through')->value('value');

        return response()->json(['data' => ['period_closed_through' => $closedThrough]]);
    }

    public function closePeriod(Request $request): JsonResponse
    {
        Gate::authorize('accounting.close_period');
        $data = $request->validate(['closed_through' => ['required', 'date']]);
        $old = BusinessSetting::query()->where('key', 'accounting.period_closed_through')->value('value');
        $setting = BusinessSetting::query()->updateOrCreate(
            ['key' => 'accounting.period_closed_through'],
            ['value' => $data['closed_through'], 'group' => 'accounting']
        );
        AuditLogger::log('accounting.period_closed', $setting, ['closed_through' => $old], ['closed_through' => $data['closed_through']]);

        return response()->json(['data' => ['period_closed_through' => $data['closed_through']]]);
    }

    public function openPeriod(Request $request): JsonResponse
    {
        Gate::authorize('accounting.close_period');
        $data = $request->validate(['closed_through' => ['nullable', 'date']]);
        $old = BusinessSetting::query()->where('key', 'accounting.period_closed_through')->value('value');
        if ($data['closed_through']) {
            BusinessSetting::query()->updateOrCreate(['key' => 'accounting.period_closed_through'], ['value' => $data['closed_through'], 'group' => 'accounting']);
        } else {
            BusinessSetting::query()->where('key', 'accounting.period_closed_through')->delete();
        }
        AuditLogger::log('accounting.period_opened', null, ['closed_through' => $old], ['closed_through' => $data['closed_through'] ?? null]);

        return response()->json(['data' => ['period_closed_through' => $data['closed_through'] ?? null]]);
    }

    public function postOpeningJournal(Request $request): JsonResponse
    {
        Gate::authorize('accounting.post');
        $data = $request->validate([
            'entry_date' => ['required', 'date'],
            'memo' => ['nullable', 'string', 'max:255'],
            'lines' => ['required', 'array', 'min:2'],
            'lines.*.account_id' => ['required', 'integer', 'exists:accounts,id'],
            'lines.*.debit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.credit' => ['nullable', 'numeric', 'min:0'],
            'lines.*.description' => ['nullable', 'string', 'max:255'],
        ]);
        $entry = $this->journals->post([
            'entry_date' => $data['entry_date'],
            'memo' => '[opening_journal] '.($data['memo'] ?? 'Opening journal'),
            'posted_by' => $request->user()->id,
        ], $data['lines']);
        AuditLogger::log('accounting.opening_journal_posted', $entry, null, $entry->toArray());

        return response()->json(['data' => $entry], 201);
    }
}
