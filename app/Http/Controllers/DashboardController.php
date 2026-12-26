<?php

namespace App\Http\Controllers;

use App\Support\Dashboard\DashboardSummary;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function __invoke(Request $request, DashboardSummary $summary): View
    {
        return view('dashboard', [
            'summary' => $summary->forUser($request->user()),
        ]);
    }
}
