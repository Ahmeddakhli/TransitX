<?php

declare(strict_types=1);

namespace App\Filament\Company\Pages;

use BackedEnum;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Concerns\InteractsWithForms;
use Filament\Forms\Contracts\HasForms;
use Filament\Notifications\Notification;
use Filament\Pages\Page;
use Filament\Schemas\Components\Section;
use Filament\Schemas\Components\Tabs;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Modules\Identity\Enums\RoleName;
use Modules\Organization\Services\SettingsRepository;

/**
 * The BUS365 "Webconfig", "Email" and "Social Media" settings, per tenant.
 *
 * Transport credentials (SMTP host, gateway secrets) deliberately stay in the
 * environment. Only the outbound identity — the from-name and from-address a
 * customer sees — is editable here, so a panel user can never read or rotate a
 * secret from the UI.
 */
class Settings extends Page implements HasForms
{
    use InteractsWithForms;

    protected string $view = 'filament.company.pages.settings';

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedCog6Tooth;


    protected static ?int $navigationSort = 90;

    protected static ?string $title = 'Settings';

    /** @var array<string, mixed> */
    public array $data = [];

    /**
     * Settings decide what every customer sees on the public site, so they are
     * limited to the tenant's own administrators.
     */
    public static function getNavigationLabel(): string
    {
        return __('Settings');
    }

    public static function canAccess(): bool
    {
        $user = auth()->user();

        if ($user === null) {
            return false;
        }

        if ($user->is_platform_admin) {
            return true;
        }

        return in_array(RoleName::CompanyAdmin->value, $user->panelRoles(), true);
    }

    public function mount(): void
    {
        abort_unless(static::canAccess(), 403);

        $this->settingsSchema()->fill($this->repository()->all($this->tenantId()));
    }

    public function form(Schema $schema): Schema
    {
        return $schema
            ->statePath('data')
            ->components([
                Tabs::make()->tabs([
                    Tabs\Tab::make('Website')->schema([
                        Section::make('Identity')->columns(2)->schema([
                            TextInput::make('site_name')->label(__('Site name'))->required()->maxLength(100),
                            TextInput::make('tagline')->maxLength(150),
                            FileUpload::make('logo_path')
                                ->label(__('Logo'))
                                ->image()
                                // Tenant-scoped directory: one operator's
                                // uploads must never land in another's folder.
                                ->directory('branding/' . $this->tenantId())
                                ->maxSize(1024),
                            FileUpload::make('favicon_path')
                                ->label(__('Favicon'))
                                ->image()
                                ->directory('branding/' . $this->tenantId())
                                ->maxSize(256),
                        ]),
                        Section::make('Contact')->columns(3)->schema([
                            TextInput::make('contact_email')->label(__('Email'))->email()->maxLength(150),
                            TextInput::make('contact_phone')->label(__('Phone'))->tel()->maxLength(40),
                            TextInput::make('contact_address')->label(__('Address'))->maxLength(250),
                        ]),
                    ]),

                    Tabs\Tab::make('Social media')->schema([
                        Section::make('Profile links')->columns(2)->schema([
                            TextInput::make('social_facebook')->label(__('Facebook'))->url()->maxLength(200),
                            TextInput::make('social_instagram')->label(__('Instagram'))->url()->maxLength(200),
                            TextInput::make('social_x')->label(__('X'))->url()->maxLength(200),
                            TextInput::make('social_youtube')->label(__('YouTube'))->url()->maxLength(200),
                            TextInput::make('social_whatsapp')
                                ->label(__('WhatsApp number'))
                                ->tel()
                                ->helperText('Digits only, including country code.')
                                ->maxLength(40),
                        ]),
                    ]),

                    Tabs\Tab::make('Localisation')->schema([
                        Section::make('Regional')->columns(3)->schema([
                            Select::make('timezone')
                                ->options(array_combine(
                                    \DateTimeZone::listIdentifiers(),
                                    \DateTimeZone::listIdentifiers(),
                                ))
                                ->searchable()
                                ->required(),
                            // Fare storage is integer piastres of a single
                            // currency; multi-currency is an explicit
                            // out-of-scope item (spec A-001), so this records
                            // the display currency only.
                            TextInput::make('currency')
                                ->label(__('Currency (ISO 4217)'))
                                ->required()
                                ->minLength(3)
                                ->maxLength(3)
                                ->helperText('Display currency. Changing this does not convert stored amounts.'),
                            Select::make('default_locale')
                                ->label(__('Default language'))
                                ->options(['en' => 'English', 'ar' => 'العربية'])
                                ->required(),
                        ]),
                    ]),

                    Tabs\Tab::make('Email')->schema([
                        Section::make('Sender identity')->columns(2)->schema([
                            TextInput::make('mail_from_name')->label(__('From name'))->maxLength(100),
                            TextInput::make('mail_from_address')->label(__('From address'))->email()->maxLength(150),
                        ])->description(
                            'SMTP host, port and credentials are configured in the deployment environment, '
                            . 'never in the panel — no one should be able to read or change a mail secret from a browser.'
                        ),
                    ]),
                ])->columnSpanFull(),
            ]);
    }

    public function save(): void
    {
        abort_unless(static::canAccess(), 403);

        /** @var array<string, mixed> $state */
        $state = $this->settingsSchema()->getState();

        $this->repository()->put($this->tenantId(), $state);

        Notification::make()->title('Settings saved')->success()->send();
    }

    /**
     * The page's form schema, via the declared accessor rather than the
     * `$this->form` magic property (which static analysis cannot see).
     */
    private function settingsSchema(): Schema
    {
        $schema = $this->getSchema('form');

        if ($schema === null) {
            throw new \RuntimeException('Settings form schema is not registered.');
        }

        return $schema;
    }

    private function repository(): SettingsRepository
    {
        return app(SettingsRepository::class);
    }

    private function tenantId(): string
    {
        return (string) filament()->getTenant()?->getKey();
    }
}
