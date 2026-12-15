<?php

declare(strict_types=1);

namespace Agenciafmd\Banners\Axon;

use Agenciafmd\Axon\Attachments\Attachment;
use Agenciafmd\Axon\Tools\ResourceTools;
use Agenciafmd\Banners\Resources\Banners\BannerResource;
use Agenciafmd\Banners\Services\BannerService;
use Illuminate\Database\Eloquent\Model;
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
        'desktop' => 'Imagem do desktop (paisagem)',
        'notebook' => 'Imagem do notebook (paisagem)',
        'mobile' => 'Imagem do celular (retrato)',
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
                'description' => 'Onde o banner aparece.',
                'enum' => BannerService::make()->locations()->keys()->all(),
            ],
            'is_active' => ['type' => 'boolean', 'title' => __('Is active'), 'description' => 'Desativado, a menos que o usuário peça.'],
            'star' => ['type' => 'boolean', 'title' => __('Star')],
            'link' => ['type' => 'string', 'title' => __('Link'), 'format' => 'uri'],
            'target' => ['type' => 'string', 'title' => __('Target'), 'enum' => ['_self', '_blank']],
            'published_at' => ['type' => 'string', 'title' => __('Published at'), 'description' => 'Data e hora (AAAA-MM-DD HH:MM).'],
            'until_then' => ['type' => 'string', 'title' => __('Until then'), 'description' => 'Data e hora (AAAA-MM-DD HH:MM).'],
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
            ->map(fn (string $label, string $column): string => $label . ', cortada em ' . $this->sizes($column) . '.')
            ->all();
    }

    #[Override]
    protected function slugFrom(): string
    {
        return 'name';
    }

    /**
     * Ao criar, o banner nasce desativado, a não ser que o pedido diga o contrário.
     */
    #[Override]
    protected function filling(Model $record, array $values): void
    {
        if (! $record->exists) {
            $record->setAttribute('is_active', $values['is_active'] ?? false);
        }
    }

    /**
     * Corta a imagem no tamanho da localização do banner, como no formulário do painel.
     */
    #[Override]
    protected function storing(Model $record, string $column, Attachment $file): string
    {
        $location = $record->getAttribute('location');
        $size = BannerService::make()->file(is_string($location) ? $location : '', $column);

        return $this->storeImage($record, $file, "banner/{$column}", $size['width'], $size['height'], 'name');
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
}
