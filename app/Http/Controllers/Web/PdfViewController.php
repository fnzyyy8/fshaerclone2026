<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * GET /pdf-view?src=/path/to.pdf&title=...: a PDF of this app opened in a new tab, inside a
 * small page with the JARS icon and a readable tab title. Chrome shows /favicon.ico (and
 * keeps an old one cached) for a PDF opened directly; this page always shows JARS.
 * Only paths on this site are accepted, never another host.
 */
class PdfViewController extends Controller
{
    public function __invoke(Request $request): View
    {
        $data = $request->validate([
            'src' => ['required', 'string', 'max:2000', 'starts_with:/', 'not_regex:#^//|\\\\#'],
            'title' => ['nullable', 'string', 'max:150'],
        ]);

        $path = strtok($data['src'], '?') ?: $data['src'];

        return view('pdf-view', [
            'src' => $data['src'],
            'title' => $data['title'] ?? (rawurldecode(basename($path)) ?: 'Dokumen'),
        ]);
    }
}
