<?php

namespace App\Services;

use App\Models\Sponsor;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;

class SponsorContractFileService
{
    public function save(Sponsor $sponsor, array $data): Sponsor
    {
        $file = $data['contract_file'] ?? null;
        unset($data['contract_file']);
        $oldPath = $sponsor->contract_file_path;
        $path = null;
        if ($file instanceof UploadedFile) {
            $path = $file->store('sponsor-contracts', 'local');
            if (! $path) {
                throw ValidationException::withMessages(['contract_file' => 'Der Vertrag konnte nicht gespeichert werden. Bitte erneut versuchen.']);
            }
            $data['contract_file_path'] = $path;
            $data['contract_file_name'] = basename(str_replace('\\', '/', $file->getClientOriginalName()));
        }
        try {
            DB::transaction(fn () => $sponsor->fill($data)->save());
        } catch (\Throwable $error) {
            if ($path) {
                Storage::disk('local')->delete($path);
            }
            throw $error;
        }
        if ($path && $oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return $sponsor;
    }

    public function download(Sponsor $sponsor)
    {
        abort_unless($sponsor->contract_file_path && Storage::disk('local')->exists($sponsor->contract_file_path), 404);

        return Storage::disk('local')->download($sponsor->contract_file_path, $sponsor->contract_file_name, ['X-Content-Type-Options' => 'nosniff', 'Cache-Control' => 'private, no-store']);
    }
}
