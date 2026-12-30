<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Process;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use ZipArchive;

/** A backup is one zip holding the whole database (database.sql) and the menu pictures (menu/*). */
class BackupService
{
    private function dir(): string
    {
        File::ensureDirectoryExists($dir = storage_path('app/private/backups'), 0750);

        return $dir;
    }

    public function path(string $name): string
    {
        abort_unless(preg_match('/^[A-Za-z0-9_-]+\.zip$/', $name) && is_file($path = $this->dir()."/$name"), 404);

        return $path;
    }

    public function list(): array
    {
        return collect(File::files($this->dir()))->filter(fn ($f) => $f->getExtension() === 'zip')->sortByDesc(fn ($f) => $f->getMTime())->values()
            ->map(fn ($f) => ['name' => $f->getFilename(), 'size' => $f->getSize(), 'created_at' => date('c', $f->getMTime())])->all();
    }

    public function create(string $label = 'backup'): string
    {
        $name = $label.'-'.now()->format('Y-m-d-His').'-'.bin2hex(random_bytes(2)).'.zip';
        $sql = tempnam(sys_get_temp_dir(), 'dump');
        $partial = $this->dir()."/$name.partial";
        try {
            $this->run([$this->tool('mysqldump'), '--single-transaction', '--quick', '--no-tablespaces', '--skip-comments', "--result-file=$sql", $this->database()]);
            $zip = new ZipArchive;
            if ($zip->open($partial, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Could not create the backup file.');
            }
            $zip->addFile($sql, 'database.sql');
            foreach (File::glob(storage_path('app/public/menu/*')) as $image) {
                $zip->addFile($image, 'menu/'.basename($image));
            }
            if (! $zip->close()) {
                throw new RuntimeException('Could not write the backup file. Check free disk space.');
            }
            // Renamed only when complete, so a half-written file is never listed as a backup.
            rename($partial, $this->dir()."/$name");
        } finally {
            File::delete([$sql, $partial]);
        }

        return $name;
    }

    public function import(UploadedFile $file): string
    {
        $zip = new ZipArchive;
        if ($zip->open($file->getRealPath()) !== true || $zip->locateName('database.sql') === false) {
            throw ValidationException::withMessages(['file' => 'This is not a backup made by this system.']);
        }
        $zip->close();
        $name = 'uploaded-'.now()->format('Y-m-d-His').'-'.bin2hex(random_bytes(2)).'.zip';
        $file->move($this->dir(), $name);

        return $name;
    }

    /** Replace all data with a backup. Returns the name of the safety backup taken first. */
    public function restore(string $name): string
    {
        $path = $this->path($name);
        $safety = $this->create('before-restore');
        $sql = tempnam(sys_get_temp_dir(), 'restore');
        $zip = new ZipArchive;
        if ($zip->open($path) !== true || ! ($source = $zip->getStream('database.sql'))) {
            throw ValidationException::withMessages(['file' => 'This backup cannot be read.']);
        }

        Artisan::call('down', ['--retry' => 30]);
        try {
            file_put_contents($sql, $source);
            $input = fopen($sql, 'r');
            $this->run([$this->tool('mysql'), $this->database()], $input);
            fclose($input);

            File::ensureDirectoryExists(storage_path('app/public/menu'));
            for ($i = 0; $i < $zip->numFiles; $i++) {
                // Only plain picture names are written, so a crafted zip cannot place files elsewhere.
                if (preg_match('#^menu/[A-Za-z0-9]+\.webp$#', $entry = $zip->getNameIndex($i))) {
                    file_put_contents(storage_path("app/public/$entry"), $zip->getFromIndex($i));
                }
            }
            DB::purge();
            Artisan::call('migrate', ['--force' => true]);
            Cache::flush();
        } finally {
            $zip->close();
            File::delete($sql);
            Artisan::call('up');
        }

        return $safety;
    }

    /** Keep every backup from the last $days days, but always at least the newest 7. */
    public function prune(int $days): int
    {
        $old = array_filter(array_slice($this->list(), 7), fn ($b) => strtotime($b['created_at']) < now()->subDays($days)->timestamp);
        foreach ($old as $backup) {
            File::delete($this->path($backup['name']));
        }

        return count($old);
    }

    private function config(string $key): string
    {
        return (string) config('database.connections.'.config('database.default').".$key");
    }

    private function database(): string
    {
        if (! in_array($this->config('driver'), ['mysql', 'mariadb'], true)) {
            throw ValidationException::withMessages(['backup' => 'Backups need a MySQL or MariaDB database.']);
        }

        return $this->config('database');
    }

    private function tool(string $name): string
    {
        return rtrim((string) config('database.client_path'), '/') === '' ? $name : rtrim(config('database.client_path'), '/')."/$name";
    }

    private function run(array $command, $input = null): void
    {
        $tool = array_shift($command);
        $connection = $this->config('unix_socket') !== ''
            ? ['--socket='.$this->config('unix_socket')]
            : ['--host='.$this->config('host'), '--port='.$this->config('port')];
        // The password goes through the environment so it never shows in the process list.
        $process = Process::timeout(1800)->env(['MYSQL_PWD' => $this->config('password')]);
        if ($input) {
            $process = $process->input($input);
        }
        $result = $process->run([$tool, ...$connection, '--user='.$this->config('username'), '--default-character-set=utf8mb4', ...$command]);
        if ($result->failed()) {
            throw new RuntimeException("$tool failed: ".mb_substr($result->errorOutput(), 0, 500));
        }
    }
}
