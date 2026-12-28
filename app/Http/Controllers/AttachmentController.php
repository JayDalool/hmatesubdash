<?php

namespace App\Http\Controllers;

use App\Models\Attachment;
use App\Models\Client;
use App\Models\Contract;
use App\Models\Quotation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

// Files kept on a private disk and served through this controller only.
class AttachmentController extends Controller
{
    // URL segment => model. Only these records take attachments.
    private const TYPES = [
        'clients' => Client::class,
        'contracts' => Contract::class,
        'quotations' => Quotation::class,
        'payments' => \App\Models\Payment::class,
    ];

    public function store(Request $request, string $type, int $id)
    {
        $model = $this->find($type, $id);
        Gate::authorize($this->permission($model, edit: true));

        $request->validate([
            'file' => [
                'required', 'file',
                'max:' . config('commercial.attachment_max_kb'),
                'mimes:' . implode(',', config('commercial.attachment_types')),
            ],
        ]);

        $file = $request->file('file');
        $disk = config('commercial.attachments_disk');
        $path = $file->store("attachments/{$type}/{$id}", $disk);

        $attachment = $model->attachments()->create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'path' => $path,
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
            'uploaded_by_user_id' => $request->user()->id,
        ]);

        activity('commercial')->causedBy($request->user())->performedOn($model)
            ->withProperties(['attachment_id' => $attachment->id, 'name' => $attachment->original_name])
            ->log('Attachment uploaded');

        return back()->with('success', 'File attached.');
    }

    public function download(Attachment $attachment)
    {
        Gate::authorize($this->permission($attachment->attachable, edit: false));

        $disk = Storage::disk(config('commercial.attachments_disk'));
        abort_unless($disk->exists($attachment->path), 404);

        return $disk->download($attachment->path, $attachment->original_name);
    }

    public function destroy(Request $request, Attachment $attachment)
    {
        Gate::authorize($this->permission($attachment->attachable, edit: true));

        Storage::disk(config('commercial.attachments_disk'))->delete($attachment->path);

        activity('commercial')->causedBy($request->user())->performedOn($attachment->attachable ?? $attachment)
            ->withProperties(['name' => $attachment->original_name])
            ->log('Attachment deleted');

        $attachment->delete();

        return back()->with('success', 'File removed.');
    }

    // Files on a ticket follow the ticket permissions. Every other attachment is a commercial
    // document (signed contracts, purchase orders, quotes), so the commercial permissions decide,
    // on a client too: clients.view alone does not show the commercial tab the files are listed
    // on. A file whose record is gone is no one's to open.
    private function permission($model, bool $edit): string
    {
        abort_if($model === null, 404);

        $area = match (true) {
            $model instanceof \App\Models\TicketMessage => 'tickets',
            $model instanceof \App\Models\Payment => 'payments',
            default => 'commercial',
        };

        return "{$area}." . ($edit ? 'edit' : 'view');
    }

    private function find(string $type, int $id)
    {
        abort_unless(isset(self::TYPES[$type]), 404);

        return self::TYPES[$type]::findOrFail($id);
    }
}
