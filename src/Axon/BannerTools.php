<?php

declare(strict_types=1);

namespace Agenciafmd\Banners\Axon;

use Agenciafmd\Axon\Attachments\Attachment;
use Agenciafmd\Axon\Tools\ResourceTools;
use Agenciafmd\Banners\Models\Banner;
use Agenciafmd\Banners\Resources\Banners\BannerResource;
use Agenciafmd\Banners\Services\BannerService;
use Agenciafmd\Support\Jobs\OptimizeImage;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use InvalidArgumentException;
use Override;

/**
 * O CRUD de banners no agente (filament-axon). As imagens vêm dos anexos do chat e são cortadas no tamanho da
 * localização, como no formulário do painel; os vídeos ficam para o painel. Um banner criado pelo chat nasce
 * desativado, a não ser que o pedido diga o contrário.
 */
final class BannerTools extends ResourceTools
{
    /**
     * Imagens que o chat grava, com a orientação de cada uma.
     *
     * @var array<string, string>
     */
    private const array IMAGES = [
        'desktop' => 'Desktop image (landscape)',
        'notebook' => 'Notebook image (landscape)',
        'mobile' => 'Mobile image (portrait)',
    ];

    public function resource(): string
    {
        return BannerResource::class;
    }

    public function columns(): array
    {
        return ['id', 'is_active', 'star', 'location', 'name', 'link', 'target', 'published_at', 'until_then'];
    }

    public function writable(): array
    {
        return [
            'name' => ['type' => 'string', 'title' => __('Name'), 'minLength' => 3, 'maxLength' => 255],
            'location' => [
                'type' => 'string',
                'title' => __('Location'),
                'description' => 'Where the banner is shown.',
                'enum' => BannerService::make()->locations()->keys()->all(),
            ],
            'is_active' => ['type' => 'boolean', 'title' => __('Active'), 'description' => 'Off unless asked.'],
            'star' => ['type' => 'boolean', 'title' => __('Star')],
            'link' => ['type' => 'string', 'title' => __('Link'), 'format' => 'uri'],
            'target' => ['type' => 'string', 'title' => __('Target'), 'enum' => ['_self', '_blank']],
            'published_at' => ['type' => 'string', 'title' => __('Published at'), 'description' => 'Date and time (YYYY-MM-DD HH:MM).'],
            'until_then' => ['type' => 'string', 'title' => __('Until then'), 'description' => 'Date and time (YYYY-MM-DD HH:MM).'],
        ];
    }

    public function required(): array
    {
        return ['name', 'location'];
    }

    public function lookup(): array
    {
        return ['name', 'slug'];
    }

    public function filters(): array
    {
        return ['location', 'is_active'];
    }

    public function files(): array
    {
        return collect(self::IMAGES)
            ->map(fn (string $label, string $column): string => $label . ', cropped to ' . $this->sizes($column) . '.')
            ->all();
    }

    /**
     * Ao criar, o banner nasce desativado e ganha um slug único a partir do nome, como no formulário do painel.
     */
    #[Override]
    protected function filling(Model $record, array $values): void
    {
        if ($record->exists) {
            return;
        }

        $record->setAttribute('is_active', $values['is_active'] ?? false);

        $name = $record->getAttribute('name');

        if (blank($record->getAttribute('slug')) && is_string($name)) {
            $record->setAttribute('slug', $this->uniqueSlug($name));
        }
    }

    /**
     * Corta a imagem no tamanho da localização do banner e a grava na pasta do formulário do painel.
     */
    #[Override]
    protected function storing(Model $record, string $column, Attachment $file): string
    {
        if (! $file->isImage()) {
            throw new InvalidArgumentException("The file \"{$file->name}\" is not an image.");
        }

        $location = $record->getAttribute('location');
        $size = BannerService::make()->file(is_string($location) ? $location : '', $column);

        $image = new ImageManager(new Driver)
            ->decodeBinary($file->contents())
            ->cover(width: $size['width'], height: $size['height']);

        $name = $record->getAttribute('name');
        $path = "media/banner/{$column}/" . date('Y/m/d') . '/'
            . str((is_string($name) ? $name : $column) . '-' . date('His') . '-' . random_int(100, 999))->slug()->toString()
            . '.jpg';

        Storage::disk('public')->put($path, (string) $image->encodeUsingFileExtension('jpg', quality: 95));

        OptimizeImage::dispatchIf(config()->boolean('filament-admix.fileupload_image_optimize', true), 'public', $path);

        return $path;
    }

    /**
     * O tamanho da imagem em cada localização (ex.: `1920x1080 on Home`).
     */
    private function sizes(string $column): string
    {
        return BannerService::make()->locations()
            ->map(static function (string $label, string $location) use ($column): string {
                $size = BannerService::make()->file($location, $column);

                return "{$size['width']}x{$size['height']} on {$label}";
            })
            ->implode(', ');
    }

    private function uniqueSlug(string $name): string
    {
        $slug = str($name)->slug()->toString();
        $candidate = $slug;
        $suffix = 1;

        while (Banner::withTrashed()->where('slug', $candidate)->exists()) {
            $candidate = $slug . '-' . ++$suffix;
        }

        return $candidate;
    }
}
