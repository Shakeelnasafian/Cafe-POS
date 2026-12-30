<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Services\BackupService;
use Illuminate\Http\Request;

class BackupController extends Controller
{
    public function __construct(private BackupService $backups) {}

    public function index()
    {
        return ['data' => $this->backups->list()];
    }

    public function store()
    {
        $name = $this->backups->create();
        ActivityLog::record('backup.created', "Created backup $name");

        return response()->json(['data' => $name], 201);
    }

    public function download(string $name)
    {
        ActivityLog::record('backup.downloaded', "Downloaded backup $name");

        return response()->download($this->backups->path($name));
    }

    public function upload(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:zip']);

        return response()->json(['data' => $this->backups->import($request->file('file'))], 201);
    }

    public function restore(Request $request, string $name)
    {
        $request->validate(['confirm' => 'required|in:RESTORE'], ['confirm.in' => 'Type RESTORE to confirm.']);
        $user = $request->user();
        $safety = $this->backups->restore($name);
        ActivityLog::create(['action' => 'backup.restored', 'description' => "{$user->name} restored backup $name. Previous data saved as $safety", 'ip' => $request->ip()]);

        return ['data' => $safety];
    }
}
