<?php
namespace App\Filament\Resources\ProductResource\Pages;

use App\Filament\Resources\ProductResource;
use Filament\Resources\Pages\CreateRecord;
use Illuminate\Database\Eloquent\Model;
use App\Filament\Support\{ProductCreationForm, ProductHighlightFields};
use App\Services\ProductCreationService;
use Filament\Actions\Action;
use Filament\Notifications\Notification;
use Filament\Schemas\Schema;
use Filament\Support\Enums\Width;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;

class CreateProduct extends CreateRecord
{
    protected static string $resource = ProductResource::class;
    protected string $view = 'filament.catalog.create-product';
    protected ?bool $hasDatabaseTransactions = false;
    protected static bool $canCreateAnother = false;

    #[Locked]
    public string $creationId;

    public function mount(): void
    {
        $this->creationId = (string) Str::uuid();
        parent::mount();
    }

    public function form(Schema $schema): Schema
    {
        return $schema->components(ProductCreationForm::schema());
    }

    public function getTitle(): string
    {
        return 'Thêm sản phẩm';
    }

    protected function mutateFormDataBeforeCreate(array $data): array
    {
        return ProductHighlightFields::merge($data);
    }

    protected function handleRecordCreation(array $data): Model
    {
        try {
            return app(ProductCreationService::class)->create(auth()->user(), $this->creationId, $data);
        } catch (ValidationException $error) {
            $keys = array_keys($this->data['variants'] ?? []);
            $errors = [];
            foreach ($error->errors() as $field => $messages) {
                if ($field === 'image') { $field = 'images'; }
                $field = preg_replace_callback('/^variants\.(\d+)\./', fn ($match) => 'variants.'.($keys[(int) $match[1]] ?? $match[1]).'.', $field);
                $errors['data.'.$field] = $messages;
            }
            Notification::make()->danger()->title('Kiểm tra thông tin sản phẩm')
                ->body(e(implode(' ', \Illuminate\Support\Arr::flatten($error->errors()))))->send();
            throw ValidationException::withMessages($errors);
        }
    }

    public function saveDraft(): void
    {
        $this->data['is_active'] = 0;
        $this->create();
    }

    protected function getFormActions(): array
    {
        return [
            Action::make('saveDraft')->label('Lưu nháp')->color('gray')->action('saveDraft'),
            $this->getCreateFormAction()->label(fn () => ($this->data['is_active'] ?? true) ? 'Lưu và xuất bản' : 'Lưu bản nháp'),
            $this->getCancelFormAction(),
        ];
    }

    public function areFormActionsSticky(): bool
    {
        return true;
    }

    public function getMaxContentWidth(): Width | string | null
    {
        return Width::Full;
    }

    protected function getRedirectUrl(): string
    {
        return static::getResource()::getUrl('edit', ['record' => $this->getRecord()]);
    }
}

