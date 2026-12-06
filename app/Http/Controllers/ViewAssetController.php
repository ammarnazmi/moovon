<?php

namespace App\Http\Controllers;

use Illuminate\Support\Facades\File;

class ViewAssetController extends Controller
{
    /**
     * Serve the CSS or JS that sits next to a Blade view.
     */
    public function __invoke(string $path)
    {
        $extension = File::extension($path);
        $filepath = resource_path('views/' . $path);

        abort_if(str_contains($path, '..') || !in_array($extension, ['css', 'js'], true) || File::missing($filepath), 404);

        // no-cache still lets browsers reuse their copy, but only after checking it's unchanged (304)
        return response()->file($filepath, [
            'Content-Type' => ($extension === 'css' ? 'text/css' : 'application/javascript') . '; charset=utf-8',
            'Cache-Control' => 'no-cache',
        ]);
    }
}
