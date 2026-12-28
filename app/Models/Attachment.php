<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class Attachment extends Model
{
    protected $fillable = ['original_name', 'path', 'mime_type', 'size', 'uploaded_by_user_id'];

    // Removes the files and rows of records being deleted. The rows are polymorphic, so the
    // database cannot cascade them, and the files would stay on disk with no way to reach them.
    // Files go only once the transaction commits, so a delete that fails keeps them.
    public static function deleteFor(string $type, array $ids): void
    {
        if ($ids === []) {
            return;
        }

        $attachments = self::where('attachable_type', $type)->whereIn('attachable_id', $ids)->get();
        self::whereKey($attachments->modelKeys())->delete();

        $paths = $attachments->pluck('path')->all();
        DB::afterCommit(fn () => Storage::disk(config('commercial.attachments_disk'))->delete($paths));
    }

    public function attachable()
    {
        return $this->morphTo();
    }

    public function uploadedBy()
    {
        return $this->belongsTo(User::class, 'uploaded_by_user_id');
    }
}
