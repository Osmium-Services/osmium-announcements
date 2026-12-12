<?php

declare(strict_types=1);

namespace Osmium\Services\OsmiumAnnouncements\Models;

use Osmium\Core\Library\ImageTools;

/**
 * An announcement's optional picture on disk: scaled down to fit (never cropped or scaled up) and written as JPG plus
 * WebP and AVIF, with small list and grid copies for the admin. A name is <folder>/<file>: the folder from the title and
 * the file from the uploaded file's name. A theme gives path() to core's imagePath(), which picks the best copy.
 */
class AnnouncementImage
{
    public const DIR = '/assets/images/announcements/';
    public const TYPES = ['image/jpeg', 'image/png', 'image/webp'];
    private const MAX_SIDE = 1200;
    /** Name suffix => longest side in pixels */
    private const THUMBS = ['list' => 136, 'grid' => 240];
    private const QUALITY = ['jpg' => 75, 'webp' => 80, 'avif' => 60];
    private const THUMB_QUALITY = ['jpg' => 75, 'webp' => 70, 'avif' => 50];
    private const SUFFIXES = ['', '-list', '-grid'];

    /**
     * @return string The new picture's name
     * @throws \InvalidArgumentException when the file is not a usable image
     */
    public static function save(string $sourcePath, string $title, string $originalName, string $root): string
    {
        $tools = new ImageTools();
        $source = $tools->load(path: $sourcePath, allowedTypes: self::TYPES);
        $name = self::name(title: $title, originalName: $originalName, root: $root);
        $dir = $root . self::DIR . \dirname($name) . '/';
        $base = \basename($name);

        $picture = $tools->fit($source, self::MAX_SIDE);
        $tools->storeVariants($picture, $dir, $base, self::QUALITY);
        foreach (self::THUMBS as $kind => $side) {
            $tools->storeVariants($tools->fit($picture, $side), $dir, $base . '-' . $kind, self::THUMB_QUALITY);
        }

        return $name;
    }

    /** The folder and file for a new picture, with -2, -3 added to the file only when taken */
    public static function name(string $title, string $originalName, string $root): string
    {
        $folder = self::slug($title) ?: 'announcement';
        $base = self::slug(\pathinfo($originalName, \PATHINFO_FILENAME)) ?: 'image';
        $dir = $root . self::DIR . $folder . '/';

        $name = $base;
        for ($number = 2; \is_file($dir . $name . '.jpg'); $number++) {
            $name = $base . '-' . $number;
        }

        return $folder . '/' . $name;
    }

    /** Whether a stored name has the shape this class writes, so a stored value can never point outside the folder */
    public static function isValidName(?string $name): bool
    {
        return $name !== null && \preg_match('#^[a-z0-9-]+/[a-z0-9-]+$#', $name) === 1;
    }

    /** The picture relative to the images folder, with no extension, for core's imagePath(); null when there is none */
    public static function path(?string $name): ?string
    {
        return self::isValidName($name) ? '/announcements/' . $name : null;
    }

    /** The URL of the picture's JPG, which the admin form previews */
    public static function url(?string $name): string
    {
        return self::isValidName($name) ? self::DIR . $name . '.jpg' : '';
    }

    /** Deletes every copy of a picture, then its folders when that leaves them empty */
    public static function remove(?string $name, string $root): void
    {
        $unusable = $name === null || !self::isValidName($name);
        if ($unusable) return;

        $dir = $root . self::DIR . \dirname($name) . '/';
        foreach (self::SUFFIXES as $suffix) {
            foreach (['' => 'jpg', 'webp/' => 'webp', 'avif/' => 'avif'] as $sub => $extension) {
                $path = $dir . $sub . \basename($name) . $suffix . '.' . $extension;
                $exists = \file_exists($path);
                if ($exists) \unlink($path);
            }
        }

        foreach (['webp/', 'avif/', ''] as $sub) {
            @\rmdir($dir . $sub); // Only succeeds on an empty folder
        }
    }

    private static function slug(string $text): string
    {
        return \substr(\trim((string) \preg_replace('/[^a-z0-9]+/', '-', \strtolower($text)), '-'), 0, 60);
    }
}
