<?php

namespace App\Http\Controllers;

use App\Services\ItemBackup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * The zip side of export and import: data plus icons. Data-only JSON keeps
 * going through api/item.
 */
class BackupController extends Controller
{
    public function __construct()
    {
        parent::__construct();
        $this->middleware('allowed');
    }

    /**
     * Download the items and their icons as a zip.
     */
    public function export(): BinaryFileResponse
    {
        $this->authorizeAdmin();

        return response()
            ->download(ItemBackup::createZip(), 'HeimdallExport.zip', ['Content-Type' => 'application/zip'])
            ->deleteFileAfterSend();
    }

    /**
     * Read an uploaded backup zip. With preview set, report what it holds
     * without saving anything; otherwise save its icons and return the items,
     * each pointing at its stored icon, for the importer to create.
     */
    public function import(Request $request): JsonResponse
    {
        $this->authorizeAdmin();

        $request->validate([
            'backup' => 'required|file|max:102400',
        ]);

        try {
            $result = ItemBackup::readZip($request->file('backup'), ! $request->boolean('preview'));
        } catch (RuntimeException $e) {
            return response()->json(['message' => $e->getMessage()], 422);
        }

        return response()->json([
            'items' => $request->boolean('preview') ? count($result['items']) : $result['items'],
            'icons' => $result['icons'],
        ]);
    }

    private function authorizeAdmin(): void
    {
        if (! adminControlsEnabled()) {
            abort(403);
        }
    }
}
