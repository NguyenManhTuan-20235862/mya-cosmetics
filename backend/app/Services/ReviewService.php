<?php
namespace App\Services;
use App\Models\{Review, User};
use Illuminate\Support\Facades\{DB, Validator};
class ReviewService
{
    public function moderate(User $actor, string $id, array $input): Review {
        abort_unless(User::find($actor->id)?->isBackoffice(), 403);
        return DB::transaction(function () use ($actor, $id, $input) {
            $row = Review::lockForUpdate()->findOrFail($id);
            $data = Validator::make($input, ['is_approved' => 'required|boolean', 'admin_reply' => 'nullable|string|max:5000'])->validate();
            $row->forceFill($data)->save();
            app(AuditService::class)->record($actor, 'review.moderated', $row, ['fields' => array_keys($data), 'is_approved' => $row->is_approved]);
            return $row;
        });
    }
}
