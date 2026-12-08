<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;

class UploadController extends Controller
{
    public function show(string $path)
    {
        $uploadDirectories = [
            $this->uploadDir(),
            public_path('uploads'),
            dirname(base_path()) . DIRECTORY_SEPARATOR . 'public_html' . DIRECTORY_SEPARATOR . 'uploads',
        ];

        foreach (array_unique($uploadDirectories) as $directory) {
            $uploadRoot = realpath($directory);
            if ($uploadRoot === false) {
                continue;
            }

            $file = realpath($uploadRoot . DIRECTORY_SEPARATOR . $path);
            $uploadRootPrefix =
                rtrim($uploadRoot, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;

            if (
                $file !== false &&
                str_starts_with($file, $uploadRootPrefix) &&
                is_file($file)
            ) {
                return response()->file($file, [
                    'Access-Control-Allow-Origin' => '*',
                    'Cross-Origin-Resource-Policy' => 'cross-origin',
                ]);
            }
        }

        abort(404);
    }
}
