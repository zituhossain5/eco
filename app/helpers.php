<?php

if (!function_exists('asset_v')) {
    /**
     * asset() plus "?v=<file modification time>": the URL changes whenever the file changes
     * (including after a deploy), so browsers may cache it for a year (see .htaccess).
     */
    function asset_v(string $path): string
    {
        static $versions = [];
        if (!array_key_exists($path, $versions)) {
            $file = \App\Support\ImageSize::resolve($path);
            $versions[$path] = $file ? @filemtime($file) : false;
        }

        return asset($path) . ($versions[$path] ? '?v=' . $versions[$path] : '');
    }
}
