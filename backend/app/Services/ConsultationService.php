<?php
namespace App\Services;
use App\Models\{ContactMessage, User};
use Illuminate\Support\Facades\{DB, Validator};
use Illuminate\Validation\{Rule, ValidationException};
class ConsultationService
{
    private function actor(User $actor): User { $fresh = User::findOrFail($actor->id); abort_unless($fresh->isBackoffice(), 403); return $fresh; }
    public function details(User $actor, int $id): array {
        $actor = $this->actor($actor); $row = ContactMessage::findOrFail($id);
        abort_unless($actor->isAdmin() || $row->assigned_to === $actor->id, 403);
        app(AuditService::class)->record($actor, 'contact.contact_viewed', $row, ['scope' => 'contact']);
        return $row->only(['name','phone','email','product_id','variant_id','source','message','status','assigned_to','internal_note']) +
            ['expected_status' => $row->status, 'expected_assignee' => $row->assigned_to];
    }
    public function claim(User $actor, int $id): void {
        $actor = $this->actor($actor);
        DB::transaction(function () use ($actor, $id) {
            $row = ContactMessage::lockForUpdate()->findOrFail($id);
            if ($row->assigned_to !== null || $row->status !== 'new') { throw ValidationException::withMessages(['status' => 'Yêu cầu đã được nhận hoặc không còn mới. Hãy tải lại.']); }
            $row->update(['assigned_to' => $actor->id, 'status' => 'in_progress']);
            app(AuditService::class)->record($actor, 'contact.claimed', $row, ['assigned_to' => $actor->id, 'status' => 'in_progress']);
        });
    }
    public function update(User $actor, int $id, array $input): ContactMessage {
        $actor = $this->actor($actor);
        return DB::transaction(function () use ($actor, $id, $input) {
            $row = ContactMessage::lockForUpdate()->findOrFail($id);
            abort_unless($actor->isAdmin() || $row->assigned_to === $actor->id, 403);
            if (($input['expected_status'] ?? null) !== $row->status || (string) ($input['expected_assignee'] ?? '') !== (string) ($row->assigned_to ?? '')) {
                throw ValidationException::withMessages(['status' => 'Trạng thái/người phụ trách đã đổi. Hãy tải lại.']);
            }
            $data = Validator::make($input, ['status' => ['required', Rule::in(['new','in_progress','resolved','closed'])],
                'internal_note' => 'nullable|string|max:10000', 'assigned_to' => 'nullable|integer'])->validate();
            if (!$actor->isAdmin()) {
                if (isset($data['assigned_to']) && $data['assigned_to'] !== $row->assigned_to && (string) $data['assigned_to'] !== (string) $row->assigned_to) { abort(403); }
                unset($data['assigned_to']);
                if ($data['status'] !== $row->status && !in_array($data['status'], match ($row->status) {
                    'in_progress' => ['resolved','closed'], 'resolved' => ['closed'], default => [],
                }, true)) { throw ValidationException::withMessages(['status' => 'Chỉ admin được mở lại yêu cầu đã hoàn tất.']); }
            } elseif (isset($data['assigned_to']) && (string) $data['assigned_to'] !== (string) $row->assigned_to &&
                !User::whereKey($data['assigned_to'])->where('is_active', true)->whereIn('role', ['admin','staff'])->exists()) {
                throw ValidationException::withMessages(['assigned_to' => 'Chọn admin/staff đang hoạt động.']);
            }
            $assignee = array_key_exists('assigned_to', $data) ? $data['assigned_to'] : $row->assigned_to;
            if ($data['status'] === 'in_progress' && !$assignee) { throw ValidationException::withMessages(['assigned_to' => 'Cần người phụ trách khi đang xử lý.']); }
            $row->fill($data)->save();
            app(AuditService::class)->record($actor, 'contact.processed', $row, ['status' => $row->status, 'assigned_to' => $row->assigned_to]);
            return $row;
        });
    }

    public function submitFromStorefront(array $v, string $principal): void
    {
        $key = $v['request_key'];
        unset($v['request_key']);
        $fp = hash('sha256', json_encode($v));
        DB::transaction(function () use ($v, $key, $principal, $fp) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?,0))', ['contact:'.$principal.':'.$key]);
            $old = DB::table('contact_requests')->where('principal_hash', $principal)->where('request_key', $key)->first();
            if ($old) {
                abort_unless(hash_equals($old->fingerprint, $fp), 409, 'Key đã dùng cho nội dung khác.');

                return;
            }
            $contact = (new ContactMessage)->forceFill($v + ['status' => 'new', 'source' => 'website']);
            $contact->save();
            DB::table('contact_requests')->insert(['principal_hash' => $principal, 'request_key' => $key, 'fingerprint' => $fp, 'contact_id' => $contact->id, 'created_at' => now(), 'updated_at' => now()]);
        });
    }
}
