<?php

namespace App\Http\Controllers;

use App\Models\RujukanOs;
use App\Services\PaparanSumberOs;
use App\Services\SumberRujukanOs;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

final class SumberRujukanOsController extends Controller
{
    public function show(Request $request, RujukanOs $os, SumberRujukanOs $catalogue)
    {
        app(\App\Services\SkopRujukan::class)->authoriseOs($request->user(), $os);
        $sources = $catalogue->sourcesFor($os);
        abort_if($sources === [], 404);
        $selected = $request->query('sumber', array_key_first($sources));
        abort_unless(is_string($selected) && isset($sources[$selected]), 404);
        $context = $request->query('senarai');
        $context = is_array($context)
            ? array_filter(Arr::only($context, ['q', 'status', 'susun', 'page']), 'is_string') : [];
        $search = $request->query('q');
        $search = is_string($search) ? mb_substr(trim($search), 0, 255) : '';
        [$sourceTitle, $filename] = $sources[$selected];
        $path = base_path('docs/references/'.$filename);
        abort_unless(is_file($path) && is_readable($path), 503, 'Sumber rujukan tidak dapat dibaca.');

        $headers = [];
        $rows = null;
        $article = null;
        if (str_ends_with($filename, '.md')) {
            $article = Str::markdown(file_get_contents($path), ['html_input' => 'strip', 'allow_unsafe_links' => false]);
            // The page owns H1 and the selected source owns H2. Nest the
            // rendered document beneath them without modifying the source.
            $article = preg_replace_callback('/<(\/?)h([1-6])>/', static fn (array $heading): string =>
                '<'.$heading[1].'h'.min(6, (int) $heading[2] + 2).'>', $article);
        } else {
            $handle = fopen($path, 'rb');
            abort_if($handle === false, 503, 'Sumber rujukan tidak dapat dibaca.');
            try {
                $headers = fgetcsv($handle, null, ',', '"', '') ?: [];
                abort_if($headers === [], 503, 'Tajuk lajur sumber tidak tersedia.');
                $headers[0] = preg_replace('/^\xEF\xBB\xBF/', '', (string) $headers[0]);
                $width = count($headers);
                $all = [];
                while (($row = fgetcsv($handle, null, ',', '"', '')) !== false) {
                    if ($row === [null]) {
                        continue;
                    }
                    abort_unless(count($row) === $width, 503, 'Sumber mengandungi baris yang tidak sepadan dengan tajuk lajur.');
                    $display = array_map([PaparanSumberOs::class, 'nilai'], $headers, $row);
                    if ($search === '' || mb_stripos(implode(' ', $row), $search) !== false
                        || mb_stripos(implode(' ', $display), $search) !== false) {
                        $all[] = $display;
                    }
                }
            } finally {
                fclose($handle);
            }

            $last = max(1, (int) ceil(count($all) / 25));
            $page = min(LengthAwarePaginator::resolveCurrentPage(), $last);
            $query = ['sumber' => $selected] + ($context ? ['senarai' => $context] : []) + ($search !== '' ? ['q' => $search] : []);
            $rows = new LengthAwarePaginator(array_slice($all, ($page - 1) * 25, 25), count($all), 25, $page,
                ['path' => $request->url(), 'query' => $query]);
        }

        return view('abm.os-catalogue.source', compact('os', 'sources', 'selected', 'sourceTitle', 'context', 'search', 'headers', 'rows', 'article'));
    }
}
