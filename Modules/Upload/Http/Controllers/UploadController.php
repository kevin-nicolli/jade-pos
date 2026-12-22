<?php

namespace Modules\Upload\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Routing\Controller;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Intervention\Image\Facades\Image;
use Modules\Upload\Entities\Upload;

class UploadController extends Controller
{
    public function filepondUpload(Request $request)
    {
        $request->validate([
            'image' => ['required', 'image', 'mimes:png,jpeg,jpg', 'max:1024'],
        ]);

        if ($request->hasFile('image')) {
            $uploaded_file = $request->file('image');
            $extension = strtolower((string) $uploaded_file->getClientOriginalExtension());
            if (!in_array($extension, ['png', 'jpeg', 'jpg'], true)) {
                $extension = 'jpg';
            }
            $filename = now()->timestamp . '-' . Str::random(12) . '.' . $extension;
            $folder = (string) Str::uuid();

            $file = Image::make($uploaded_file)->encode($extension);

            Storage::put('temp/' . $folder . '/' . $filename, $file);

            Upload::create([
                'folder' => $folder,
                'filename' => $filename
            ]);

            return $folder;
        }

        return false;
    }

    public function filepondDelete(Request $request)
    {
        $folder = trim((string) $request->getContent());

        if (!preg_match('/^[A-Za-z0-9-]{1,64}$/', $folder)) {
            abort(404);
        }

        $upload = Upload::where('folder', $folder)->first();
        if (!$upload) {
            abort(404);
        }

        Storage::deleteDirectory('temp/' . $upload->folder);
        $upload->delete();

        return response(null);
    }

    public function dropzoneUpload(Request $request)
    {
        $request->validate([
            'file' => ['required', 'file', 'image', 'mimes:png,jpeg,jpg', 'max:1024'],
        ]);

        $file = $request->file('file');
        $extension = strtolower((string) $file->getClientOriginalExtension());
        if (!in_array($extension, ['png', 'jpeg', 'jpg'], true)) {
            $extension = 'jpg';
        }
        $filename = now()->timestamp . '-' . Str::random(12) . '.' . $extension;

        Storage::putFileAs('temp/dropzone/', $file, $filename);

        return response()->json([
            'name' => $filename,
            'original_name' => $file->getClientOriginalName(),
        ]);
    }

    public function dropzoneDelete(Request $request)
    {
        $validated = $request->validate([
            'file_name' => ['required', 'string', 'max:255', 'regex:/^(?!.*\.\.)[A-Za-z0-9][A-Za-z0-9._-]*$/'],
        ]);

        $path = 'temp/dropzone/' . $validated['file_name'];
        if (!Storage::exists($path)) {
            abort(404);
        }

        Storage::delete($path);

        return response()->json($validated['file_name'], 200);
    }
}
