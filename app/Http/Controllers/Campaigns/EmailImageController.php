<?php

namespace App\Http\Controllers\Campaigns;

use App\Http\Controllers\Controller;
use App\Services\Campaigns\InlineImages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Image uploads from the visual editor (GrapesJS asset manager). The images are hosted on
 * the public disk so that the email links to them instead of embedding them.
 */
class EmailImageController extends Controller
{
    public function store(Request $request, InlineImages $images): JsonResponse
    {
        $request->validate([
            'files' => ['required', 'array', 'min:1', 'max:10'],
            'files.*' => ['required', 'file', 'mimes:png,jpg,jpeg,gif,webp', 'max:'.(InlineImages::MAX_BYTES / 1024)],
        ], [], ['files' => 'imágenes', 'files.*' => 'imagen']);

        /** @var array<int, UploadedFile> $files */
        $files = $request->file('files');
        $urls = [];

        foreach ($files as $file) {
            $url = $images->storeBytes((string) $file->get());

            if ($url === null) {
                throw ValidationException::withMessages(['files' => 'El archivo «'.$file->getClientOriginalName().'» no es una imagen válida.']);
            }

            $urls[] = ['src' => $url, 'name' => $file->getClientOriginalName()];
        }

        // Format expected by the GrapesJS asset manager.
        return response()->json(['data' => $urls]);
    }
}
