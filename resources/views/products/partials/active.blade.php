{{-- The Active checkbox of Add product and the product page; $active: whether it is ticked. --}}
@php $invalid = $errors->has('is_active'); @endphp
<div class="flex items-start gap-2.5 sm:col-span-2">
    <input type="checkbox" id="is_active" name="is_active" value="1" @checked($active)
           aria-describedby="is_active-help{{ $invalid ? ' is_active-error' : '' }}" @if($invalid) aria-invalid="true" @endif
           @class(['mt-0.5 h-4 w-4 rounded text-blue-600 focus:ring-blue-600', 'border-[#dc3c3d]' => $invalid, 'border-black/[.24]' => ! $invalid])>
    <div>
        <label for="is_active" class="text-[13px] font-medium text-gray-900">Active</label>
        <p id="is_active-help" class="mt-0.5 text-xs text-gray-600">Only active products can be picked for a license.</p>
        @error('is_active')
            <p id="is_active-error" class="mt-1 flex items-start gap-1 text-xs font-medium text-[#a32222]">
                <x-heroicon-m-exclamation-circle class="mt-px h-3.5 w-3.5 shrink-0" aria-hidden="true" />{{ $message }}
            </p>
        @enderror
    </div>
</div>
