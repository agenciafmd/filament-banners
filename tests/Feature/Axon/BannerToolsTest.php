<?php

declare(strict_types=1);

namespace Agenciafmd\Banners\Tests\Feature\Axon;

use Agenciafmd\Admix\Database\Factories\RoleFactory;
use Agenciafmd\Admix\Database\Factories\UserFactory;
use Agenciafmd\Admix\Models\User;
use Agenciafmd\Admix\Permissions\PermissionRegistry;
use Agenciafmd\Axon\Tools\AxonToolProvider;
use Agenciafmd\Banners\Database\Factories\BannerFactory;
use Agenciafmd\Banners\Models\Banner;
use Agenciafmd\Banners\Resources\Banners\BannerResource;
use Filament\ChatAi\Models\Conversation;
use Filament\ChatAi\Models\ConversationFile;
use Filament\ChatAi\Support\ChatAiContext;
use Filament\ChatAi\Tools\ChatAiTool;
use Filament\ChatAi\Tools\ToolResult;
use Filament\Facades\Filament;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Intervention\Image\Drivers\Imagick\Driver;
use Intervention\Image\ImageManager;
use Tests\TestCase;

use function Pest\Laravel\actingAs;

pest()->extend(TestCase::class)->use(RefreshDatabase::class);

beforeEach(function (): void {
    if (! class_exists(AxonToolProvider::class)) {
        $this->markTestSkipped('agenciafmd/filament-axon não está instalado no projeto.');
    }

    Storage::fake();
    Storage::fake('local');
    Storage::fake('public');
    Filament::setCurrentPanel('admix');
});

/**
 * @param  array<string, mixed>  $arguments
 */
function callBannerTool(string $name, array $arguments, ?User $user = null): ToolResult
{
    $user ??= UserFactory::new()->create()->fresh();
    assert($user instanceof User);
    actingAs($user, 'admix-web');

    $tool = collect(resolve(AxonToolProvider::class)->tools($user, new ChatAiContext('admix')))
        ->first(static fn (ChatAiTool $tool): bool => $tool->name === $name);
    assert($tool instanceof ChatAiTool);

    return $tool->call($arguments);
}

/**
 * Uma imagem que o usuário anexou no chat, guardada como o chatai guarda.
 */
function attachedImage(User $user, int $width, int $height): ConversationFile
{
    $path = 'chatai/uploads/' . $width . 'x' . $height . '.png';
    Storage::disk('local')->put($path, (string) new ImageManager(new Driver)->createImage($width, $height)->encodeUsingFileExtension('png'));

    $conversation = Conversation::query()->create(['user_type' => $user->getMorphClass(), 'user_id' => $user->getKey(), 'panel_id' => 'admix']);

    return ConversationFile::query()->create([
        'conversation_id' => $conversation->getKey(),
        'user_type' => $user->getMorphClass(),
        'user_id' => $user->getKey(),
        'kind' => ConversationFile::KIND_UPLOAD,
        'name' => 'banner.png',
        'mime' => 'image/png',
        'size' => Storage::disk('local')->size($path),
        'disk' => 'local',
        'path' => $path,
    ]);
}

it('publishes the list of banners as read-only and the changes to banners as confirmed tools', function (): void {
    $tools = collect(resolve(AxonToolProvider::class)->tools(UserFactory::new()->create(), new ChatAiContext('admix')))
        ->filter(static fn (ChatAiTool $tool): bool => str_starts_with($tool->name, 'banners_'))
        ->mapWithKeys(static fn (ChatAiTool $tool): array => [$tool->name => $tool->readOnly]);

    expect($tools->all())->toBe([
        'banners_list' => true,
        'banners_create' => false,
        'banners_update' => false,
        'banners_delete' => false,
    ]);
});

it('creates an inactive banner with a unique slug made from the name', function (): void {
    BannerFactory::new()->create(['name' => 'Promoção de verão', 'slug' => 'promocao-de-verao']);

    $result = callBannerTool('banners_create', ['name' => 'Promoção de verão', 'location' => 'home']);

    expect($result->isError())->toBeFalse()
        ->and(Banner::query()->latest('id')->firstOrFail())
        ->slug->toBe('promocao-de-verao-2')
        ->is_active->toBeFalse()
        ->location->toBe('home');
});

it('answers the creation with the translated labels of the fields', function (): void {
    app()->setLocale('pt_BR');

    $result = callBannerTool('banners_create', ['name' => 'Natal', 'location' => 'home']);

    expect($result->data)
        ->toMatchArray(['Nome' => 'Natal', 'Localização' => 'home', 'Ativo' => 'Não'])
        ->not->toHaveKeys(['name', 'Link']);
});

it('answers the change with only the fields that changed', function (): void {
    app()->setLocale('pt_BR');
    BannerFactory::new()->create(['name' => 'Black Friday', 'link' => 'https://fmd.test/antigo']);

    $result = callBannerTool('banners_update', ['record' => 'Black Friday', 'link' => 'https://fmd.test/novo']);

    expect($result->data)->toBe([
        'before' => ['Link' => 'https://fmd.test/antigo'],
        'after' => ['Link' => 'https://fmd.test/novo'],
    ]);
});

it('changes only the fields sent to the banner found by its name', function (): void {
    $banner = BannerFactory::new()->create(['name' => 'Black Friday', 'link' => 'https://fmd.test/antigo', 'target' => '_self']);

    $result = callBannerTool('banners_update', ['record' => 'Black Friday', 'link' => 'https://fmd.test/novo']);

    expect($result->isError())->toBeFalse()
        ->and($banner->refresh())
        ->link->toBe('https://fmd.test/novo')
        ->target->toBe('_self');
});

it('asks which banner when the text matches more than one', function (): void {
    BannerFactory::new()->create(['name' => 'Natal loja']);
    BannerFactory::new()->create(['name' => 'Natal site']);

    $result = callBannerTool('banners_update', ['record' => 'Natal', 'star' => true]);

    expect($result->error)->toContain('Mais de um registro corresponde');
});

it('deletes the banner found by its slug', function (): void {
    $banner = BannerFactory::new()->create(['slug' => 'campanha-inverno']);

    $result = callBannerTool('banners_delete', ['record' => 'campanha-inverno']);

    expect($result->isError())->toBeFalse()
        ->and($banner->refresh()->trashed())->toBeTrue();
});

it('does not delete a banner without the permission to delete it', function (): void {
    $banner = BannerFactory::new()->create(['slug' => 'campanha-inverno']);
    $role = RoleFactory::new()
        ->withPermissions([
            PermissionRegistry::permissionKey(BannerResource::class, 'viewAny'),
            PermissionRegistry::permissionKey(BannerResource::class, 'update'),
        ])
        ->create();
    $user = UserFactory::new()->create(['role_id' => $role->getKey()])->fresh();
    assert($user instanceof User);

    $result = callBannerTool('banners_delete', ['record' => 'campanha-inverno'], $user);

    expect($result->error)->toBe('O usuário não tem permissão para excluir este registro.')
        ->and($banner->refresh()->trashed())->toBeFalse();
});

it('lists the banners that match the search and the filters, with the total', function (): void {
    BannerFactory::new()->create(['name' => 'Natal home', 'location' => 'home']);
    BannerFactory::new()->create(['name' => 'Natal outro', 'location' => 'other']);
    BannerFactory::new()->create(['name' => 'Páscoa home', 'location' => 'home']);

    $result = callBannerTool('banners_list', ['search' => 'Natal', 'location' => 'home']);

    expect($result->data)
        ->toMatchArray(['total' => 1, 'page' => 1])
        ->and(collect($result->data['rows'] ?? [])->pluck('name')->all())->toBe(['Natal home']);
});

it('puts an attached image on the banner, cropped to the size of its location', function (): void {
    config()->set('filament-banners.locations.home.files.desktop.width', 1600);
    config()->set('filament-banners.locations.home.files.desktop.height', 900);
    $user = UserFactory::new()->create()->fresh();
    assert($user instanceof User);
    $banner = BannerFactory::new()->create(['name' => 'Verão', 'location' => 'home']);

    $result = callBannerTool('banners_update', ['record' => 'Verão', 'desktop' => attachedImage($user, 3000, 2000)->getKey()], $user);

    $path = $banner->refresh()->desktop;
    expect($result->isError())->toBeFalse()
        ->and($path)->toStartWith('media/banner/desktop/')
        ->and(getimagesizefromstring((string) Storage::disk('public')->get((string) $path)))->toMatchArray([0 => 1600, 1 => 900]);
});

it('does not take an attachment of another user', function (): void {
    $owner = UserFactory::new()->create()->fresh();
    assert($owner instanceof User);
    $banner = BannerFactory::new()->create(['name' => 'Verão', 'desktop' => null]);

    $result = callBannerTool('banners_update', ['record' => 'Verão', 'desktop' => attachedImage($owner, 300, 200)->getKey()]);

    expect($result->error)->toStartWith('Nenhum anexo do usuário tem o file id')
        ->and($banner->refresh()->desktop)->toBeNull();
});
