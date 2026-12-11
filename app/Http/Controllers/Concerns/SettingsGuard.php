<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AuditLog;
use App\Models\Branch;
use App\Models\SchoolSetting;
use App\Services\SettingsService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Step 9 — shared guards for the Settings controllers.
 *
 * Branch isolation: settings always act on the CURRENT branch
 * (SetCurrentBranch: branch users locked to their own, Super Admin
 * session branch). A crafted branch_id in the payload is never used
 * to reach another branch — it is ignored (and rejected by the
 * branch/user controllers where it would widen access).
 */
trait SettingsGuard
{
    protected function settings(): SettingsService
    {
        return app(SettingsService::class);
    }

    protected function branch(): Branch
    {
        $branch = $this->settings()->currentBranch();
        abort_if(! $branch, 404);

        // A branch user can never act on another branch's settings.
        $user = auth()->user();
        abort_if($user?->branch_id && (int) $user->branch_id !== (int) $branch->id, 403);

        return $branch;
    }

    protected function setting(): SchoolSetting
    {
        return $this->settings()->forBranch($this->branch());
    }

    protected function canManage(): bool
    {
        return (bool) auth()->user()?->can('manage_settings');
    }

    /** Super Admin (no home branch) manages every branch. */
    protected function manageAll(): bool
    {
        return auth()->user() && auth()->user()->branch_id === null;
    }

    protected function audit(string $action, string $description, ?int $branchId = null, $model = null, ?array $changes = null): void
    {
        AuditLog::record($action, $description, $branchId ?? $this->settings()->currentBranch()?->id, $model, $changes);
    }

    /** Real-MIME image rule (content sniffed, never extension alone). */
    protected function imageRules(): array
    {
        return ['nullable', 'file', 'image', 'mimetypes:image/jpeg,image/png,image/webp', 'max:2048'];
    }

    /**
     * Store an uploaded image on the private disk with a random name
     * (storage/app/private — outside web root, never executable) and
     * delete the replaced file. Returns the new path or null.
     */
    protected function storeImage(Request $request, string $field, string $dir, ?string $oldPath): ?string
    {
        $file = $request->file($field);
        if (! $file || ! $file->isValid()) {
            return null;
        }
        $path = $file->store($dir, 'local');
        if ($oldPath && $oldPath !== $path) {
            Storage::disk('local')->delete($oldPath);
        }

        return $path;
    }

    protected function deleteImage(?string $path): void
    {
        if ($path) {
            Storage::disk('local')->delete($path);
        }
    }

    /** Boolean that may arrive as 1/0/"1"/true/false. */
    protected function boolInput(Request $request, string $key, bool $default): bool
    {
        return $request->has($key) ? $request->boolean($key) : $default;
    }

    protected function optionList(array $values): array
    {
        return array_map(
            fn ($v) => ['value' => $v, 'label' => (string) $v],
            array_values($values),
        );
    }
}
