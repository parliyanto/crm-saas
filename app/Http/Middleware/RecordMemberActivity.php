<?php

namespace App\Http\Middleware;

use App\Support\CurrentWorkspace;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/** Mencatat kapan anggota terakhir membuka halaman, untuk panel pemilik. */
class RecordMemberActivity
{
    public function __construct(private readonly CurrentWorkspace $current) {}

    public function handle(Request $request, Closure $next): Response
    {
        // Tab yang dibiarkan terbuka terus memanggil Livewire; itu bukan tanda orangnya aktif.
        if ($this->current->get() && ! $request->hasHeader('X-Livewire')) {
            $request->user()->recordActivityIn($this->current->get());
        }

        return $next($request);
    }
}
