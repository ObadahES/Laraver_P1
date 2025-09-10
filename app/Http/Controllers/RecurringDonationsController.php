<?php

namespace App\Http\Controllers;

use App\Models\RecurringDonation;
use App\Models\wallet;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Http\Request;
class RecurringDonationsController extends Controller
{
    public function index(): JsonResponse
    {
        $user_id = auth()->user()->id;
        $rec = RecurringDonation::where('user_id', $user_id)->get();
        return response()->json([
            'recurring_donations' => $rec
        ]);
    }
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'amount' => 'required|numeric',
            'period' => 'required|in:daily,weekly,monthly,yearly',
            'start_date' => 'date|required',
            'type' => 'required|in:food,education,health,most_need',
            'wallet_pin' => 'required',
            'reminder_notification' => 'required'
        ]);
        $user_id = auth()->user()->id;
        $wallet = wallet::where('user_id', $user_id)->first();
        if (!$wallet) {
            return response()->json([
                'error' => 'you haven\'t created a wallet'
            ]);
        }
        $req_date = Carbon::parse($request->start_date);
        if ($req_date->isToday() || $req_date->isPast()) {
            return response()->json([
                'message' => 'the starting date must be in the future'
            ]);
        }
        $start = Carbon::parse($request->start_date);
        $period = $request->period;
        $nextdate = match ($period) {
            'daily' => $start->copy()->addDay(),
            'weekly' => $start->copy()->addWeek(),
            'monthly' => $start->copy()->addMonth(),
            'yearly' => $start->copy()->addYear(),
            default => throw new InvalidArgumentException("Invalid period: $period")
        };
        $rem = 0;
        if ($request->reminder_notification == "one_day_before") {
            $rem = 2;
        } else if ($request->reminder_notification == "when_the_time_comes") {
            $rem = 1;
        }
        RecurringDonation::create([
            'user_id' => $user_id,
            'type' => $request->type,
            'amount' => $request->amount,
            'period' => $request->period,
            'start_date' => $request->start_date,
            'next_run' => $request->start_date,
            'is_active' => true,
            'reminder' => $rem
        ])->save();
        return response()->json([
            'from' => auth()->user()->full_name,
            'to' => "{$request->type} campaigns",
            'amount' => $request->amount,
            'payment_method' => 'Donation wallet',
            'time' => Carbon::now(),
            'type_of_repetition' => $request->period,
        ]);
    }
    public function destroy($id): JsonResponse
    {
        $rec = RecurringDonation::where('id', $id)->first();
        if ($rec->user_id != auth()->user()->id) {
            return response()->json(['message' => 'you are not authorized to view this record']);
        }
        $rec->update(['is_active' => false]);
        $total = $rec->run_count * $rec->amount;
        return response()->json([
            'message' => 'Recurring Donation has been stopped',
            'info' => $rec,
            'total' => $total
        ]);

    }
    public function typesOfRecurringDonations(Request $request)
    {
        // Identify the column’s underlying type
        $col = DB::selectOne("
            SELECT data_type, udt_schema, udt_name
            FROM information_schema.columns
            WHERE table_name = ? AND column_name = ?
        ", ['recurring_donations', 'type']);

        $types = [];

        if ($col && $col->data_type === 'USER-DEFINED') {
            // It’s a real PostgreSQL enum → query the enum labels
            // Need schema-qualification and quoting
            $schema = $col->udt_schema; // usually 'public'
            $enum = $col->udt_name;

            $sql = 'SELECT unnest(enum_range(NULL::"' . $schema . '"."' . $enum . '")) AS value';
            $rows = DB::select($sql);
            $types = array_map(fn($r) => $r->value, $rows);
        } else {
            // Not an enum → fall back to distinct values found in the table
            $rows = DB::select('SELECT DISTINCT type AS value FROM recurring_donations ORDER BY 1');
            $types = array_map(fn($r) => $r->value, $rows);
        }

        // Manually add your item at the start
        array_unshift($types, 'all'); // change 'all' to whatever you want

        return response()->json(['types' => $types]);
    }
}
