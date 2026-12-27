<?php

namespace App\Services\Control;

use App\Models\Subscription;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class SubscriptionService
{
    public function hasActiveSubscription(User $user, ?CarbonInterface $now = null): bool
    {
        return $user->subscriptions()
            ->effectivelyActive($now ?? now())
            ->exists();
    }

    /**
     * @return array{
     *     total: int,
     *     active: int,
     *     trial: int,
     *     grace: int,
     *     cancelled: int,
     *     expired: int,
     *     revoked: int
     * }
     */
    public function summary(): array
    {
        $counts = [
            'total' => 0,
            'active' => 0,
            'trial' => 0,
            'grace' => 0,
            'cancelled' => 0,
            'expired' => 0,
            'revoked' => 0,
        ];

        $rows = Subscription::query()
            ->select('status', DB::raw('COUNT(*) as aggregate'))
            ->groupBy('status')
            ->get();

        foreach ($rows as $row) {
            $status = (string) $row->status;
            $count = (int) $row->aggregate;
            $counts['total'] += $count;

            if (array_key_exists($status, $counts)) {
                $counts[$status] = $count;
            }
        }

        return $counts;
    }
}
