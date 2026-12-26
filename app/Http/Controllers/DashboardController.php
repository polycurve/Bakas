<?php

namespace App\Http\Controllers;

use App\Support\Dashboard\DashboardSummary;
use App\Support\Search\GlobalSearch;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardSummary $summary, GlobalSearch $search): View
    {
        return view('dashboard', [
            'summary' => $summary->forUser($request->user()),
            'search' => $search->forUser($request->user(), (string) $request->query('q', '')),
        ]);
    }
}
