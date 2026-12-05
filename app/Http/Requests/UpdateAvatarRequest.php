<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class UpdateAvatarRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * Layer 1 of the upload defence: reject anything that is not obviously an image.
     *
     *  - extensions: the CLIENT file name must end in an image extension (blocks shell.php, x.phtml, ...)
     *  - mimetypes:  the MIME type is sniffed from the file CONTENT with libmagic,
     *                not taken from the browser's Content-Type header
     *  - dimensions: getimagesize() must be able to parse it as an image, and the
     *                pixel size is capped to stop "decompression bomb" uploads
     *
     * SVG is not allowed: it is XML and can carry <script>.
     * These checks are NOT enough on their own (a valid JPEG can still hide PHP in
     * its metadata), which is why AvatarProcessor re-encodes every upload.
     */
    public function rules(): array
    {
        return [
            'avatar' => [
                'required',
                'file',
                'max:2048', // KB
                'extensions:jpg,jpeg,png,webp',
                'mimetypes:image/jpeg,image/png,image/webp',
                'dimensions:min_width=16,min_height=16,max_width=4096,max_height=4096',
            ],
        ];
    }
}
