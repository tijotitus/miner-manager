<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateAvatarRequest;
use App\Services\AvatarProcessor;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProfileController extends Controller
{
    public function show(Request $request): View
    {
        return view('profile.show', ['user' => $request->user()]);
    }

    public function updateAvatar(UpdateAvatarRequest $request, AvatarProcessor $processor): RedirectResponse
    {
        $user = $request->user();
        $newPath = $processor->store($request->file('avatar'));

        $oldPath = $user->avatar_path;
        $user->forceFill(['avatar_path' => $newPath])->save();

        if ($oldPath) {
            Storage::disk(AvatarProcessor::DISK)->delete($oldPath);
        }

        return redirect()->route('profile.show')->with('status', 'Profile picture updated.');
    }

    /**
     * Avatars live outside the web root, so they are streamed through PHP with
     * headers that stop the browser from treating them as anything but a JPEG.
     */
    public function avatar(Request $request): StreamedResponse
    {
        $path = $request->user()->avatar_path;
        $disk = Storage::disk(AvatarProcessor::DISK);

        abort_unless($path && $disk->exists($path), 404);

        return $disk->response($path, 'avatar.jpg', [
            'Content-Type' => 'image/jpeg',
            'X-Content-Type-Options' => 'nosniff',
            'Content-Security-Policy' => "default-src 'none'; sandbox",
            'Cache-Control' => 'private, max-age=300',
        ], 'inline');
    }
}
