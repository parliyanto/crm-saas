<?php

namespace App\Http\Controllers;

use App\Enums\Role;
use App\Models\Workspace;
use App\Support\CurrentWorkspace;
use App\Support\WorkspaceExport;
use Filament\Facades\Filament;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Hak admin atas data perusahaannya: mengunduh semuanya, dan membatalkan penghapusan. */
class WorkspaceDataController extends Controller
{
    public function download(Request $request): BinaryFileResponse
    {
        $workspace = app(CurrentWorkspace::class)->get();
        abort_unless($request->user()->roleIn($workspace) === Role::Admin, 403);

        set_time_limit(600);
        $path = tempnam(sys_get_temp_dir(), 'crm');
        WorkspaceExport::save($path);

        return response()
            ->download($path, "data-{$workspace->slug}-".now(config('crm.timezone'))->toDateString().'.xlsx', [
                'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'Cache-Control' => 'no-store',
            ])
            ->deleteFileAfterSend();
    }

    /** Di luar panel, karena perusahaan yang menunggu dihapus sudah tertutup. */
    public function keep(Request $request, Workspace $workspace): RedirectResponse
    {
        abort_unless($request->user()->roleIn($workspace) === Role::Admin, 403);
        abort_unless($workspace->cancelDeletion(), 410);

        return redirect(Filament::getPanel('app')->getUrl($workspace));
    }
}
