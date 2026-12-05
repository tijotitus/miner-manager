# Part 2 – Code review

## Original code

```php
public function updatePool(Request $request, $minerId)
{
    $miner = Miner::find($minerId);
    $miner->pool_url = $request->pool_url;
    $miner->worker = $request->worker;
    $miner->save();
    return back();
}

public function avatar(Request $request)
{
    $file = $request->file('avatar');
    $file->move(public_path('uploads'), $file->getClientOriginalName());
    return back();
}
```

## Problems in `updatePool`

| # | Severity | Problem |
|---|----------|---------|
| 1 | **Critical** | **No authorization (IDOR).** Any logged-in user can change *any* miner by changing `$minerId` in the URL, which redirects someone else's hash rate to their own pool. This is direct theft. |
| 2 | **High** | **No validation.** `pool_url` can be anything: `http://…`, `javascript:…`, an empty string, a 10 MB string, or text with newlines. `worker` is not validated either. |
| 3 | **High** | **Missing input wipes data.** If `pool_url` or `worker` is left out of the request, `$request->pool_url` returns `null`. That either overwrites the real value with null or throws a DB integrity error (500). |
| 4 | **High** | **No audit trail.** There is no record of who changed the pool, when, from which IP, or what the old and new values were, so a hijack cannot be investigated or reverted. |
| 5 | **High** | **No rate limiting.** The endpoint can be scripted or brute-forced across miner IDs. |
| 6 | Medium | **`Miner::find()` returns `null` for an unknown ID**, so the next line fails with *"Attempt to assign property on null"* and returns a 500. That leaks a stack trace if `APP_DEBUG` is on, and lets an attacker tell which IDs exist. Use route-model binding or `findOrFail()`. |
| 7 | Medium | **The method does more than its name says.** `updatePool` also changes `worker`, and the column is called `worker` here but `worker_name` elsewhere. Only the fields this action is meant to change should be updatable. |
| 8 | Medium | **Race condition.** Without a transaction and row lock, two concurrent requests can both read the same "old" value, so the audit log would be wrong. The audit row and the update must also succeed or fail together. |
| 9 | Low | **`back()` relies on the `Referer` header.** If there is no Referer (some privacy settings strip it), the redirect goes somewhere unexpected. The user gets no success or error message either. Redirect to a named route with a flash message instead. |
| 10 | Low | **`$minerId` has no type**, and there is no sign the route sits behind `auth` and CSRF (`web` group, `PUT`/`PATCH`, not `GET`). |

## Problems in `avatar`

| # | Severity | Problem |
|---|----------|---------|
| 1 | **Critical** | **Remote code execution.** The file goes into `public/uploads`, which is the web root, under the **client's chosen name**. Uploading `shell.php` and then requesting `/uploads/shell.php` runs it. |
| 2 | **Critical** | **No validation of any kind.** There is no type, size, extension or content check. `.php`, `.phtml`, `.phar`, `.html`, `.svg` and `.htaccess` are all accepted. With Apache, an uploaded `.htaccess` containing `AddType application/x-httpd-php .jpg` makes every `.jpg` in the folder executable. |
| 3 | **High** | **The client filename is trusted.** It can overwrite another user's file (`avatar.jpg` is common), and it may contain odd characters or Unicode tricks such as `x.php%00.jpg` and RTL overrides. |
| 4 | **High** | **A "valid" image can still carry code.** Even with extension and MIME checks, a polyglot JPEG with `<?php … ?>` inside an EXIF or comment block passes `getimagesize()`. It can then be run through an LFI bug or a misconfigured server (`cgi.fix_pathinfo=1`, `/uploads/x.jpg/.php`). The bytes have to be re-encoded, not just checked. |
| 5 | **High** | **Stored XSS.** An `.html` or `.svg` file served from the app's own domain runs JavaScript with the user's session. |
| 6 | Medium | **Calling `move()` on `null` crashes.** If no file is sent, `$request->file('avatar')` is `null` → 500. |
| 7 | Medium | **No size or dimension limit and no rate limit.** This allows disk filling and decompression bombs (a tiny file that decodes to 50 000 × 50 000 pixels). |
| 8 | Medium | **The upload is never saved against the user**, so the app cannot show it, and old files are never deleted. |
| 9 | Low | **Avatars in `public/` can be read by anyone without logging in**, and the file names can be guessed. |

## Fixed version

These are the same fixes the app uses, in
[app/Http/Controllers/MinerController.php](app/Http/Controllers/MinerController.php),
[app/Http/Controllers/ProfileController.php](app/Http/Controllers/ProfileController.php),
[app/Services/PoolChanger.php](app/Services/PoolChanger.php) and
[app/Services/AvatarProcessor.php](app/Services/AvatarProcessor.php).
Below they are written as one self-contained piece so it reads in one place.

```php
// routes/web.php
Route::middleware('auth')->group(function () {
    Route::put('/miners/{miner}/pool', [MinerController::class, 'updatePool'])
        ->middleware('throttle:pool-updates')            // 10/min per user + 30/min per IP
        ->name('miners.pool.update');

    Route::post('/profile/avatar', [ProfileController::class, 'avatar'])
        ->middleware('throttle:avatar-uploads')          // 5/min per user
        ->name('profile.avatar.update');
});
```

```php
// MinerController
public function updatePool(Request $request, Miner $miner): RedirectResponse   // route-model binding → 404, never null
{
    Gate::authorize('update', $miner);                   // MinerPolicy: $user->id === $miner->user_id → otherwise 403

    $validated = $request->validate([
        'pool_url'    => ['required', 'string', 'max:255', new StratumUrl],   // stratum+tcp:// or stratum+ssl://host:port only
        'worker_name' => ['sometimes', 'required', 'string', 'max:64', 'regex:/^[A-Za-z0-9._-]+$/'],
    ]);

    DB::transaction(function () use ($request, $miner, $validated) {
        $locked = Miner::whereKey($miner->id)->lockForUpdate()->firstOrFail();
        $oldPoolUrl = $locked->pool_url;

        $locked->fill($validated)->save();               // only validated keys; user_id is not fillable

        if ($locked->wasChanged('pool_url')) {
            PoolChangeAudit::create([                    // append-only model (update/delete throw)
                'user_id'      => $request->user()->id,
                'miner_id'     => $locked->id,
                'old_pool_url' => $oldPoolUrl,
                'new_pool_url' => $locked->pool_url,
                'ip_address'   => $request->ip(),        // correct behind a proxy via TrustProxies
                'user_agent'   => Str::limit((string) $request->userAgent(), 500, ''),
            ]);                                          // created_at = time of change
        }
    });

    return redirect()->route('miners.pool.edit', $miner)->with('status', 'Pool updated.');
}
```

```php
// ProfileController
public function avatar(Request $request): RedirectResponse
{
    $request->validate([
        'avatar' => [
            'required', 'file', 'max:2048',
            'extensions:jpg,jpeg,png,webp',                   // client file name extension
            'mimetypes:image/jpeg,image/png,image/webp',      // sniffed from CONTENT (libmagic), not the browser header
            'dimensions:max_width=4096,max_height=4096',      // must parse as an image; blocks pixel bombs
        ],
    ]);

    // Never keep the uploaded bytes: decode to pixels and write a brand-new JPEG.
    // Comments, EXIF, appended data and any hidden "<?php" are dropped.
    $src = @imagecreatefromstring(file_get_contents($request->file('avatar')->getRealPath()));
    if ($src === false) {
        throw ValidationException::withMessages(['avatar' => 'Not a valid image.']);
    }

    $scale = min(1, 512 / max(imagesx($src), imagesy($src)));
    $dst = imagecreatetruecolor(max(1, (int) (imagesx($src) * $scale)), max(1, (int) (imagesy($src) * $scale)));
    imagefill($dst, 0, 0, imagecolorallocate($dst, 255, 255, 255));
    imagecopyresampled($dst, $src, 0, 0, 0, 0, imagesx($dst), imagesy($dst), imagesx($src), imagesy($src));
    ob_start();
    imagejpeg($dst, null, 85);
    $jpeg = ob_get_clean();

    // Server-chosen random name, forced .jpg, PRIVATE disk (storage/app/private), outside the web root.
    $path = 'avatars/'.Str::uuid().'.jpg';
    Storage::disk('local')->put($path, $jpeg);

    $user = $request->user();
    $old = $user->avatar_path;
    $user->forceFill(['avatar_path' => $path])->save();
    if ($old) {
        Storage::disk('local')->delete($old);
    }

    return redirect()->route('profile.show')->with('status', 'Profile picture updated.');
}

// Served through PHP, never straight from disk by the web server:
public function showAvatar(Request $request)
{
    $path = $request->user()->avatar_path;
    abort_unless($path && Storage::disk('local')->exists($path), 404);

    return Storage::disk('local')->response($path, 'avatar.jpg', [
        'Content-Type'            => 'image/jpeg',
        'X-Content-Type-Options'  => 'nosniff',
        'Content-Security-Policy' => "default-src 'none'; sandbox",
    ], 'inline');
}
```

As a final layer, nginx sends **only** `public/index.php` to PHP-FPM, so even a
`.php` file that somehow landed under `public/` would return 404 rather than run
(see the README).
