<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\ManualCodeGenerationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Symfony\Component\HttpFoundation\RedirectResponse;

class KeyGeneratorController extends Controller
{
    public function store(Request $request, ManualCodeGenerationService $manualCodeGeneration): JsonResponse|RedirectResponse
    {
        $validated = $request->validate([
            // Empty: no print type, the guest picks the layout at the booth (like CGV codes).
            'print_type' => ['nullable', 'string', Rule::in($manualCodeGeneration->eligiblePrintTypes())],
            'print_count' => ['required', 'integer', 'min:1', 'max:100'],
        ], [], [
            'print_type' => 'print type',
            'print_count' => 'print count',
        ]);

        $emptyPrintType = ($validated['print_type'] ?? null) === null;
        $product = $emptyPrintType
            ? $manualCodeGeneration->productForEmptyPrintType()
            : $manualCodeGeneration->productForPrintType($validated['print_type']);

        if ($product === null) {
            if ($request->expectsJson()) {
                return response()->json([
                    'message' => 'Tidak ada produk dengan print type tersebut.',
                    'errors' => ['print_type' => ['Tidak ada produk dengan print type tersebut.']],
                ], 422);
            }

            return redirect()->route('dashboard')
                ->withErrors(['print_type' => 'Tidak ada produk dengan print type tersebut.'])
                ->withInput();
        }

        $user = $request->user();
        abort_unless($user instanceof User, 403);

        $code = $manualCodeGeneration->generate($user, $product, (int) $validated['print_count'], $emptyPrintType);

        if ($code === null) {
            if ($request->expectsJson()) {
                return response()->json(['message' => 'Gagal membuat kode unik. Coba lagi.'], 500);
            }

            return redirect()->route('dashboard')
                ->with('generationError', 'Gagal membuat kode unik. Coba lagi.')
                ->withInput();
        }

        if ($request->expectsJson()) {
            return response()->json(['code' => $code, 'print_type' => $emptyPrintType ? null : (string) $product->type]);
        }

        return redirect()->route('dashboard')->with('generatedCode', $code)->with('generatedEmptyType', $emptyPrintType);
    }
}
