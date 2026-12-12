<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\NotificationState;
use App\Models\User;
use App\Support\NotificationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * In-application notification inbox (PRD §17).
 *
 * Alerts are derived from live ledger/inventory data by NotificationService
 * and are permission-filtered per recipient. Read/unread state is stored per
 * user keyed by the alert's stable key, so it survives value changes and does
 * not duplicate across refreshes.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications) {}

    public function index(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $rows = $this->decorate($this->notifications->forUser($user), $user);

        if ($request->boolean('unread')) {
            $rows = array_values(array_filter($rows, fn (array $row) => ! $row['read']));
        }

        if ($severity = $request->query('severity')) {
            $rows = array_values(array_filter($rows, fn (array $row) => $row['severity'] === $severity));
        }

        return response()->json([
            'data' => $rows,
            'meta' => [
                'count' => count($rows),
                'unread_count' => $this->unreadCount($this->notifications->forUser($user), $user),
                'generated_at' => now()->toIso8601String(),
            ],
        ]);
    }

    /**
     * Mark specific notifications read by their stable keys.
     */
    public function markRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $data = $request->validate([
            'keys' => ['required', 'array', 'min:1'],
            'keys.*' => ['required', 'string', 'max:191'],
        ]);

        $valid = array_column($this->notifications->forUser($user), 'key');
        $keys = array_values(array_intersect($data['keys'], $valid));

        foreach ($keys as $key) {
            NotificationState::query()->updateOrCreate(
                ['user_id' => $user->id, 'notification_key' => $key],
                ['read_at' => now()],
            );
        }

        return response()->json([
            'data' => ['marked' => count($keys)],
            'meta' => ['unread_count' => $this->unreadCount($this->notifications->forUser($user), $user)],
        ]);
    }

    /**
     * Mark every currently visible notification read for this user.
     */
    public function markAllRead(Request $request): JsonResponse
    {
        /** @var User $user */
        $user = $request->user();

        $keys = array_column($this->notifications->forUser($user), 'key');
        $now = now();

        foreach ($keys as $key) {
            NotificationState::query()->updateOrCreate(
                ['user_id' => $user->id, 'notification_key' => $key],
                ['read_at' => $now],
            );
        }

        return response()->json([
            'data' => ['marked' => count($keys)],
            'meta' => ['unread_count' => 0],
        ]);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function decorate(array $rows, User $user): array
    {
        $keys = array_column($rows, 'key');
        $states = NotificationState::query()
            ->where('user_id', $user->id)
            ->whereIn('notification_key', $keys)
            ->get()
            ->keyBy('notification_key');

        return array_map(function (array $row) use ($states): array {
            $state = $states->get($row['key']);
            $readAt = $state?->read_at;

            $row['read'] = $readAt !== null;
            $row['read_at'] = $readAt?->toIso8601String();

            return $row;
        }, $rows);
    }

    /**
     * @param  array<int, array<string, mixed>>  $rows
     */
    private function unreadCount(array $rows, User $user): int
    {
        $keys = array_column($rows, 'key');
        if ($keys === []) {
            return 0;
        }

        $read = NotificationState::query()
            ->where('user_id', $user->id)
            ->whereIn('notification_key', $keys)
            ->whereNotNull('read_at')
            ->count();

        return count($keys) - $read;
    }
}
