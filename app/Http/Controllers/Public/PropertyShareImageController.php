<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\Unit;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\Response;

class PropertyShareImageController extends Controller
{
    public const WIDTH = 1200;

    public const HEIGHT = 630;

    private const MAX_SOURCE_BYTES = 20 * 1024 * 1024;

    public function __invoke(string $slug, int $image): Response
    {
        $photo = Unit::active()->where('slug', $slug)->firstOrFail()->images()->findOrFail($image);
        $path = $photo->publicStoragePath();
        abort_if($path === null, 404);

        $data = $this->readSource($path);
        $preview = $data === null ? null : $this->makeJpeg($data);
        $maxAge = $preview === null ? 300 : 86400;
        if ($preview === null) {
            $logo = file_get_contents(public_path('images/booktala-logo.png'));
            $preview = $logo === false ? null : $this->makeJpeg($logo, contain: true);
        }
        abort_if($preview === null, 404);

        return response($preview, 200, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) strlen($preview),
            'Cache-Control' => 'public, max-age='.$maxAge,
        ]);
    }

    private function readSource(string $path): ?string
    {
        $stream = Storage::disk('public')->readStream($path);
        if (! is_resource($stream)) {
            return null;
        }

        try {
            $data = stream_get_contents($stream, self::MAX_SOURCE_BYTES + 1);

            return $data !== false && strlen($data) <= self::MAX_SOURCE_BYTES ? $data : null;
        } finally {
            fclose($stream);
        }
    }

    private function makeJpeg(string $data, bool $contain = false): ?string
    {
        $dimensions = @getimagesizefromstring($data);
        if ($dimensions === false || $dimensions[0] * $dimensions[1] > 24_000_000) {
            return null;
        }

        $source = @imagecreatefromstring($data);
        if ($source === false) {
            return null;
        }

        [$width, $height] = $dimensions;
        $cropWidth = $contain ? $width : min($width, max(1, (int) floor($height * self::WIDTH / self::HEIGHT)));
        $cropHeight = $contain ? $height : min($height, max(1, (int) floor($width * self::HEIGHT / self::WIDTH)));
        $scale = min(self::WIDTH * 0.7 / $width, self::HEIGHT * 0.7 / $height, 1);
        $scaledWidth = $contain ? (int) ceil($width * $scale) : self::WIDTH;
        $scaledHeight = $contain ? (int) ceil($height * $scale) : self::HEIGHT;

        $canvas = imagecreatetruecolor(self::WIDTH, self::HEIGHT);
        imagefill($canvas, 0, 0, imagecolorallocate($canvas, 255, 255, 255));
        imagecopyresampled(
            $canvas, $source,
            (int) floor((self::WIDTH - $scaledWidth) / 2),
            (int) floor((self::HEIGHT - $scaledHeight) / 2),
            intdiv($width - $cropWidth, 2),
            intdiv($height - $cropHeight, 2),
            $scaledWidth, $scaledHeight, $cropWidth, $cropHeight,
        );

        foreach ([82, 65, 45] as $quality) {
            ob_start();
            imagejpeg($canvas, null, $quality);
            $jpeg = ob_get_clean();
            if ($jpeg !== '' && strlen($jpeg) < 550_000) {
                return $jpeg;
            }
        }

        return null;
    }
}
