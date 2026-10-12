<?php

namespace App\Filament\Support;

use Illuminate\Validation\ValidationException;

class ActionValidation
{
    public static function run($livewire, callable $operation): mixed
    {
        try { return $operation(); }
        catch (ValidationException $exception) {
            // Some business errors have no matching input (e.g. stock shortage in a confirmation dialog).
            \Filament\Notifications\Notification::make()->title('Chưa thể lưu thao tác')
                ->body(e(implode(' ', \Illuminate\Support\Arr::flatten($exception->errors()))))->danger()->send();
            $path = 'mountedActions.' . array_key_last($livewire->mountedActions) . '.data.';
            $errors = [];
            foreach ($exception->errors() as $field => $messages) {
                $errors[str_starts_with($field, $path) ? $field : $path . $field] = $messages;
            }
            throw ValidationException::withMessages($errors);
        }
    }
}
