<?php
namespace App\Services;

use App\Models\InventoryBatch;
use App\Models\InventoryMovement;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class InventoryService
{
    public const REASONS = ['import' => 'Nhập kho', 'export' => 'Xuất kho', 'sale' => 'Bán theo đơn', 'return' => 'Hoàn theo đơn', 'damaged' => 'Hư hỏng', 'adjust' => 'Điều chỉnh'];

    public function receive(array $data, int $quantity, ?int $actorId, ?string $operationKey = null): InventoryBatch
    {
        StoreOwnedWrites::assertLocal('InventoryService.receive');
        $actor = $this->actor($actorId);
        if ($actor && !$actor->isAdmin()) { $data['import_price'] = 0; }
        $operationKey ??= 'stock:' . \Illuminate\Support\Str::uuid();
        return DB::transaction(function () use ($data, $quantity, $actorId, $operationKey) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$operationKey]);
            if ($old = InventoryMovement::where('operation_key', $operationKey)->first()) {
                if ($old->reason !== 'import' || $old->change_qty !== $quantity || $old->batch->variant_id !== ($data['variant_id'] ?? null) ||
                    $old->batch->batch_code !== ($data['batch_code'] ?? null)) { $this->invalid('Khóa nhập kho đã được dùng cho lô khác.'); }
                return $old->batch;
            }
            \Illuminate\Support\Facades\Validator::make($data, [
                'variant_id' => 'required|uuid|exists:product_variants,id', 'batch_code' => 'required|string|max:80',
                'expiry_date' => 'required|date', 'mfg_date' => 'nullable|date|before_or_equal:expiry_date',
                'received_at' => 'sometimes|required|date', 'import_price' => 'nullable|integer|min:0|max:999999999999',
            ])->validate();
            \App\Models\ProductVariant::whereKey($data['variant_id'])->lockForUpdate()->firstOrFail();
            if (InventoryBatch::where('variant_id', $data['variant_id'])->where('batch_code', $data['batch_code'])->exists()) {
                throw ValidationException::withMessages(['batch_code' => 'Mã lô đã tồn tại cho SKU này.']);
            }
            if ($quantity < 0) { $this->invalid('Số lượng nhập phải từ 0 trở lên.'); }
            $batch = InventoryBatch::create($data);
            if ($quantity > 0) { $this->move($batch, $quantity, 'import', 'Nhập lô ban đầu', $actorId, $operationKey); }
            return $batch->refresh();
        });
    }

    public function move(InventoryBatch $batch, int $change, string $reason, ?string $note, ?int $actorId, ?string $operationKey = null): InventoryMovement
    {
        StoreOwnedWrites::assertLocal('InventoryService.move');
        $actor = $this->actor($actorId);
        if (in_array($reason, ['sale', 'return'], true)) { $this->invalid('Bán/hoàn theo đơn chỉ thao tác từ đơn hàng.'); }
        if ($reason === 'adjust' && $actor && !$actor->isAdmin()) { abort(403); }
        if (!filled($note)) { $this->invalid('Cần ghi lý do thao tác kho.'); }
        $operationKey ??= 'stock:' . \Illuminate\Support\Str::uuid();
        return $this->write($batch, $change, $reason, $note, $actorId, $operationKey);
    }

    public function moveUnits(InventoryBatch $batch,array $input,int $actorId): InventoryMovement
    {
        StoreOwnedWrites::assertLocal('InventoryService.moveUnits');
        $actor=$this->actor($actorId);
        $data=\Illuminate\Support\Facades\Validator::make($input,[
            'reason'=>['required',\Illuminate\Validation\Rule::in($actor->isAdmin()?['import','export','damaged','adjust']:['import','export','damaged'])],
            'quantity'=>'required|integer|min:1|max:2147483647',
            'direction'=>[\Illuminate\Validation\Rule::requiredIf(($input['reason']??null)==='adjust'),'nullable',\Illuminate\Validation\Rule::in(['increase','decrease'])],
            'note'=>'required|string|max:2000','operation_key'=>'required|string|max:160',
        ])->validate();
        $decrease=in_array($data['reason'],['export','damaged'],true) || ($data['reason']==='adjust' && $data['direction']==='decrease');
        return $this->move($batch,($decrease?-1:1)*(int)$data['quantity'],$data['reason'],$data['note'],$actorId,$data['operation_key']);
    }

    private function actor(?int $id): ?\App\Models\User
    {
        if ($id === null && app()->runningInConsole()) { return null; }
        $actor = $id ? \App\Models\User::find($id) : null;
        abort_unless($actor?->isBackoffice(), 403);
        return $actor;
    }

    public function updateMetadata(InventoryBatch $batch, array $input, int $actorId): InventoryBatch
    {
        StoreOwnedWrites::assertLocal('InventoryService.updateMetadata');
        abort_unless($this->actor($actorId)?->isAdmin(), 403);
        return DB::transaction(function () use ($batch, $input) {
            $locked = InventoryBatch::lockForUpdate()->findOrFail($batch->id);
            $data = \Illuminate\Support\Arr::only($input, ['batch_code', 'mfg_date', 'expiry_date', 'import_price', 'received_at']);
            if ($locked->movements()->exists()) {
                foreach (['batch_code', 'mfg_date', 'expiry_date', 'received_at'] as $field) {
                    if (array_key_exists($field, $data)) {
                        throw ValidationException::withMessages([$field => 'Lô đã phát sinh: trường này bị khóa để bảo vệ lịch sử.']);
                    }
                }
            }
            \Illuminate\Support\Facades\Validator::make(array_merge($locked->getAttributes(), $data), [
                'batch_code' => 'required|string|max:80', 'expiry_date' => 'required|date',
                'mfg_date' => 'nullable|date|before_or_equal:expiry_date', 'received_at' => 'required|date',
                'import_price' => 'nullable|integer|min:0|max:999999999999',
            ])->validate();
            $locked->fill($data)->save(); return $locked;
        });
    }

    public function orderMovement(InventoryBatch $batch, int $change, string $reason, \App\Models\Order $order,
        \App\Models\User $actor, string $operationKey): InventoryMovement
    {
        StoreOwnedWrites::assertLocal('InventoryService.orderMovement');
        $this->actor($actor->id);
        if (!in_array($reason, ['sale', 'return', 'damaged'], true) || DB::transactionLevel() < 1) {
            throw new \LogicException('Order movements require the order transaction.');
        }
        if (!$order->items()->where('batch_id', $batch->id)->where('variant_id', $batch->variant_id)->exists()) {
            $this->invalid('Lô không thuộc dòng hàng của đơn.');
        }
        return $this->write($batch, $change, $reason, 'Đơn ' . $order->order_code, $actor->id, $operationKey, $order->id);
    }

    private function write(InventoryBatch $batch, int $change, string $reason, ?string $note, ?int $actorId,
        string $operationKey, ?string $orderId = null): InventoryMovement
    {
        \Illuminate\Support\Facades\Validator::make(['operation_key' => $operationKey, 'note' => $note],
            ['operation_key' => 'required|string|max:160', 'note' => 'nullable|string|max:2000'])->validate();
        return DB::transaction(function () use ($batch, $change, $reason, $note, $actorId, $operationKey, $orderId) {
            $locked = InventoryBatch::query()->lockForUpdate()->findOrFail($batch->getKey());
            if ($old = InventoryMovement::where('operation_key', $operationKey)->first()) {
                if ($old->batch_id !== $locked->id || $old->change_qty !== $change || $old->reason !== $reason || $old->order_id !== $orderId) {
                    $this->invalid('Khóa thao tác đã được dùng cho dữ liệu khác.');
                }
                return $old;
            }
            if (!array_key_exists($reason, self::REASONS) || $change === 0 ||
                (in_array($reason, ['import', 'return'], true) && $change < 0) ||
                (in_array($reason, ['export', 'sale', 'damaged'], true) && $change > 0)) {
                $this->invalid('Nhập/hoàn dùng số dương; xuất/hỏng dùng số âm; điều chỉnh không được bằng 0.');
            }
            $quantity = $locked->quantity + $change;
            if ($quantity < 0 || $quantity > 2147483647) { $this->invalid('Số lượng tồn kho không hợp lệ hoặc không đủ để xuất.'); }
            $locked->forceFill(['quantity' => $quantity])->save();
            $movement = new InventoryMovement();
            $movement->forceFill(['batch_id' => $locked->id, 'change_qty' => $change, 'reason' => $reason,
                'note' => $note, 'created_by' => $actorId, 'operation_key' => $operationKey, 'order_id' => $orderId])->save();
            return $movement;
        });
    }

    private function invalid(string $message): never
    {
        throw ValidationException::withMessages(['change_qty' => $message]);
    }
}

