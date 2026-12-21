<?php

// Writes public/mix-manifest.json for the committed bundles, without a build (RELEASE_PLAN §1.1, O12).
//
// With APP_ENV=production the layouts call mix(), which reads this file; without it every page answers 500.
// Each entry is the path plus "?id=" and the first 20 hex characters of the md5 of the file, the rule of
// Laravel Mix's version(). The md5 is taken from the file as git stores it (the index, i.e. what a deploy
// checks out on Linux), not from the working tree: on Windows the working tree may have CRLF where git has LF,
// and css/admin.css is stored with CRLF.
//
// After rebuilding a bundle: `git add` the bundle first, then run this script and commit both together.
// tests/Unit/MixManifestTest.php fails while the manifest does not match the bundles.
//
// Usage (repository root): php tools/release/mix-manifest.php

const MIX_MANIFEST_PATHS = [
    '/js/admin.js',
    '/css/admin.css',
    '/css/public.css',
    '/js/public.js',
    '/components/ckeditor4/ckeditor.js',
    '/components/ckeditor4/contents.css',
    '/components/ckeditor4/lang/fr.js',
    '/components/ckeditor4/lang/es.js',
    '/components/ckeditor4/lang/nl.js',
    '/components/ckeditor4/lang/en.js',
];

$root = dirname(__DIR__, 2);

function indexedBlob(string $root, string $file): string
{
    $process = proc_open(
        ['git', '-C', $root, 'cat-file', 'blob', ':'.$file],
        [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
        $pipes
    );
    $blob = stream_get_contents($pipes[1]);
    $error = stream_get_contents($pipes[2]);
    fclose($pipes[1]);
    fclose($pipes[2]);
    if (proc_close($process) !== 0) {
        fwrite(STDERR, "git cat-file failed for $file (not in the index?): $error");
        exit(1);
    }

    return $blob;
}

$manifest = [];
foreach (MIX_MANIFEST_PATHS as $path) {
    $id = substr(md5(indexedBlob($root, 'public'.$path)), 0, 20);
    $manifest[$path] = $path.'?id='.$id;
    echo $manifest[$path], PHP_EOL;
}

file_put_contents(
    $root.'/public/mix-manifest.json',
    json_encode($manifest, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES)."\n"
);
echo 'Written: public/mix-manifest.json', PHP_EOL;
