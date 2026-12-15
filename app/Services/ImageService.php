<?php

namespace App\Services;

use App\Support\UploadStorage;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Gd\Driver;
use Intervention\Image\ImageManager;

class ImageService
{
    public function upload($file, string $path, string $type = 'avatar'): string
    {
        $config = config("image.$type");
        $private = UploadStorage::isPrivate($path);
        $disk = Storage::disk($private ? UploadStorage::privateDisk() : config('jetstream.profile_photo_disk', 'public'));
        $visibility = $private ? 'private' : 'public';
        $manager = new ImageManager(new Driver());

        $image = $manager->read($file)
            ->scaleDown(width: $config['width'], height: $config['width'])
            ->toJpeg($config['quality']);

        if (! $disk->put($path, (string) $image, $visibility)) {
            throw new \RuntimeException('Image storage failed.');
        }

        if (isset($config['thumb'])) {
            $thumbPath = str_replace('.jpg', '_thumb.jpg', $path);
            $thumbnail = $manager->read($file)
                ->cover($config['thumb'], $config['thumb'])
                ->toJpeg($config['quality']);

            if (! $disk->put($thumbPath, (string) $thumbnail, $visibility)) {
                throw new \RuntimeException('Thumbnail storage failed.');
            }
        }

        return $path;
    }
}
