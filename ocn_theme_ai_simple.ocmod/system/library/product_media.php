<?php
namespace Opencart\System\Library\Extension\OcnThemeAiSimple;

final class ProductMedia {
    public static function videoPath(mixed $value, bool $captions = false): bool {
        if (!is_string($value) || strlen($value) > 256) return false;
        $extensions = $captions ? 'vtt' : 'mp4|webm';
        return (bool)preg_match('~\Acatalog/(?:[a-z0-9_-]+/)*[a-z0-9_.-]+\.(?:' . $extensions . ')\z~i', $value);
    }

    public static function parse(string $text): ?array {
        if (strlen($text) > 65536) return null;
        $result = [];
        foreach (preg_split('/\R/', trim($text), -1, PREG_SPLIT_NO_EMPTY) as $line) {
            if (trim($line) === '') continue;
            $fields = array_map('trim', explode('|', $line));
            $id = filter_var($fields[0], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            $video = $fields[1] ?? '';
            $captions = $fields[2] ?? '';
            if (!$id || isset($result[$id]) || count($fields) > 3 || count($result) >= 200 ||
                !self::videoPath($video) || ($captions !== '' && !self::videoPath($captions, true))) return null;
            $result[$id] = ['video' => $video, 'captions' => $captions];
        }
        return $result;
    }

    public static function available(mixed $path, bool $captions = false): string {
        if (!self::videoPath($path, $captions)) return '';
        $root = realpath(DIR_IMAGE);
        $file = realpath(DIR_IMAGE . $path);
        if (!$root || !$file || !str_starts_with($file, $root . DIRECTORY_SEPARATOR) || !is_file($file)) return '';
        return 'image/' . $path;
    }
}
