<?php

namespace App\Http\Controllers;

use App\Services\DashboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function search(Request $request, DashboardService $service): JsonResponse
    {
        $term = trim((string) $request->query('q', ''));

        if (mb_strlen($term) < 2) {
            return response()->json(['students' => [], 'inquiries' => [], 'registrations' => [], 'staff' => [], 'vouchers' => [], 'receipts' => []]);
        }

        return response()->json($service->search($term));
    }
}
