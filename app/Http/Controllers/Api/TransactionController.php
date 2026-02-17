<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Transaction;
use App\Models\Category;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

class TransactionController extends Controller
{
    public function index(Request $request)
    {
        $query = Transaction::with('category')
            ->where('user_id', $request->user()->id);

        if ($request->has('date')) {
            $query->whereDate('transaction_date', $request->date);
        }

        elseif ($request->has('month') && $request->has('year')) {
            $query->whereMonth('transaction_date', $request->month)
                ->whereYear('transaction_date', $request->year);
        }

        $transactions = $query->orderBy('transaction_date', 'desc')
            ->orderBy('id', 'desc')
            ->paginate(50);

        return response()->json($transactions);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'category_id' => 'required|exists:categories,id',
            'amount' => 'required|numeric|min:0.01',
            'transaction_date' => 'required|date',
            'description' => 'nullable|string|max:255',
        ]);

        $category = Category::where('id', $validated['category_id'])
            ->where('user_id', $request->user()->id)
            ->firstOrFail();

        $transaction = $request->user()->transactions()->create([
            'category_id' => $validated['category_id'],
            'amount' => $validated['amount'],
            'transaction_date' => $validated['transaction_date'],
            'description' => $validated['description'] ?? '',
        ]);

        return response()->json([
            'message' => 'Movimiento guardado',
            'data' => $transaction
        ], 201);
    }

    public function stats(Request $request)
    {
        $userId = $request->user()->id;

        $query = DB::table('transactions')
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->select('categories.type', DB::raw('SUM(transactions.amount) as total'))
            ->where('transactions.user_id', $userId);

        if ($request->has('date')) {
            $query->whereDate('transactions.transaction_date', $request->date);
            $period = $request->date;
        } else {
            $month = $request->month ?? Carbon::now()->month;
            $year = $request->year ?? Carbon::now()->year;
            $query->whereMonth('transactions.transaction_date', $month)
                ->whereYear('transactions.transaction_date', $year);
            $period = "$month-$year";
        }

        $stats = $query->groupBy('categories.type')->get();

        $income = $stats->firstWhere('type', 'income')->total ?? 0;
        $expense = $stats->firstWhere('type', 'expense')->total ?? 0;

        return response()->json([
            'period' => $period,
            'total_income' => (float) $income,
            'total_expense' => (float) $expense,
            'balance' => (float) ($income - $expense)
        ]);
    }

    public function history(Request $request)
    {
        $userId = $request->user()->id;
        $months = collect([]);
        for ($i = 5; $i >= 0; $i--) {
            $date = \Carbon\Carbon::now()->subMonths($i);
            $months->push([
                'month' => $date->month,
                'year' => $date->year,
                'label' => $date->translatedFormat('M Y') // Ej: "Ene 2026"
            ]);
        }

        $data = $months->map(function ($period) use ($userId) {
            $income = Transaction::where('user_id', $userId)
                ->whereMonth('transaction_date', $period['month'])
                ->whereYear('transaction_date', $period['year'])
                ->whereHas('category', fn($q) => $q->where('type', 'income'))
                ->sum('amount');

            $expense = Transaction::where('user_id', $userId)
                ->whereMonth('transaction_date', $period['month'])
                ->whereYear('transaction_date', $period['year'])
                ->whereHas('category', fn($q) => $q->where('type', 'expense'))
                ->sum('amount');

            return [
                'label' => ucfirst($period['label']),
                'income' => $income,
                'expense' => $expense,
                'balance' => $income - $expense
            ];
        });

        return response()->json($data);
    }

    public function categoryBreakdown(Request $request)
    {
        $userId = $request->user()->id;
        $month = \Carbon\Carbon::now()->month;
        $year = \Carbon\Carbon::now()->year;

        $breakdown = DB::table('transactions')
            ->join('categories', 'transactions.category_id', '=', 'categories.id')
            ->select('categories.name', 'categories.color', DB::raw('SUM(transactions.amount) as total'))
            ->where('transactions.user_id', $userId)
            ->where('categories.type', 'expense') // Solo graficamos gastos en la torta
            ->whereMonth('transactions.transaction_date', $month)
            ->whereYear('transactions.transaction_date', $year)
            ->groupBy('categories.name', 'categories.color')
            ->orderByDesc('total')
            ->get();

        return response()->json($breakdown);
    }
}
