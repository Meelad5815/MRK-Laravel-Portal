<?php

namespace App\\Http\\Controllers;

use Illuminate\\Http\\JsonResponse;
use Illuminate\\Http\\Request;
use Illuminate\\Support\\Facades\\DB;

class CrmSheetsFeedController extends Controller
{
    /**
     * Read-only CRM snapshot for the private Google Apps Script bridge.
     * Laravel/MySQL remains the source of truth; only approved CRM fields leave this endpoint.
     */
    public function __invoke(Request $request): JsonResponse
    {
        $expected = (string) config('services.mrk_crm_sheets.token');
        $provided = (string) $request->bearerToken();

        abort_if(strlen($expected) < 32, 503, 'CRM Sheets sync is not configured.');
        abort_unless($provided !== '' && hash_equals($expected, $provided), 401);

        $leads = DB::table('leads')->orderBy('id')->get([
            'id', 'name', 'email', 'phone', 'project_type', 'message', 'status',
            'customer_id', 'created_at', 'updated_at',
        ]);

        $customers = DB::table('customers')->orderBy('id')->get([
            'id', 'name', 'email', 'phone', 'company', 'source', 'status',
            'priority', 'notes', 'last_contacted_at', 'next_follow_up_at',
            'created_at', 'updated_at',
        ]);

        $orders = DB::table('work_orders')->orderBy('id')->get([
            'id', 'reference', 'customer_id', 'customer_name', 'customer_phone',
            'service_name', 'description', 'status', 'government_fee', 'service_fee',
            'total_amount', 'paid_amount', 'due_date', 'notes', 'created_at', 'updated_at',
        ]);

        $transactions = DB::table('cash_transactions')->orderBy('id')->get([
            'id', 'type', 'category', 'description', 'amount', 'transaction_date',
            'customer_id', 'work_order_id', 'created_at', 'updated_at',
        ]);

        return response()->json([
            'schema_version' => 1,
            'generated_at' => now()->toIso8601String(),
            'leads' => $leads,
            'customers' => $customers,
            'work_orders' => $orders,
            'cash_transactions' => $transactions,
        ])->header('Cache-Control', 'no-store, private');
    }
}
