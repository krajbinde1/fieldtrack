<?php

namespace App\Filament\Resources\ExpenseClaims\Pages;

use App\Filament\Resources\ExpenseClaims\ExpenseClaimResource;
use App\Models\ExpenseClaim;
use App\Services\Expenses\ExpenseClaimService;
use Filament\Resources\Pages\EditRecord;
use Illuminate\Database\Eloquent\Model;

class EditExpenseClaim extends EditRecord
{
    use SavesExpenseClaimForm;

    protected static string $resource = ExpenseClaimResource::class;

    protected function getFormActions(): array
    {
        return [
            $this->draftAction(),
            $this->submitAction(),
            $this->getCancelFormAction(),
        ];
    }

    protected function mutateFormDataBeforeFill(array $data): array
    {
        $record = $this->getRecord();
        if ($record instanceof ExpenseClaim) {
            $data['payment_type'] = $record->payment_type?->value ?? 'reimbursement';
            $data['items'] = $record->items->map(fn ($item): array => [
                'expense_date' => $item->expense_date?->toDateString(),
                'type' => $item->type instanceof \BackedEnum ? $item->type->value : null,
                'amount' => $item->amount,
                'description' => $item->description,
            ])->all();
        }

        return $data;
    }

    protected function handleRecordUpdate(Model $record, array $data): Model
    {
        [$items, $receipts] = $this->claimPayload($data);
        if ($record instanceof ExpenseClaim) {
            $record->loadMissing('items.attachments');
            foreach ($items as $index => $item) {
                $existing = $record->items->values()->get($index);
                if (! $existing instanceof \App\Models\ExpenseItem) {
                    continue;
                }
                $items[$index]['id'] = $existing->id;
                $kept = $existing->attachments->pluck('id')->map(fn ($id): int => (int) $id)->all();
                $items[$index]['keep_attachment_ids'] = $kept === [] && $existing->hasReceipt() ? ['legacy'] : $kept;
            }
        }

        return app(ExpenseClaimService::class)->save(
            auth()->user(),
            $items,
            $receipts,
            $this->submitClaim,
            $record instanceof ExpenseClaim ? $record : null,
            null,
            $data['payment_type'] ?? null,
        );
    }

    protected function getRedirectUrl(): string
    {
        return ExpenseClaimResource::getUrl('index');
    }
}
