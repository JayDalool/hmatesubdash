{{-- Monthly or annual: a renewal adds one term, and the expiring window depends on it. --}}
<div class="xl:col-span-3">
    <label class="form-label" for="term">Term</label>
    <select id="term" name="term" class="input" @if($required ?? true) required @endif @isset($hint) aria-describedby="term-hint" @endisset>
        <option value="">Select term</option>
        @foreach(['monthly' => 'Monthly', 'annual' => 'Annual'] as $value => $label)
            <option value="{{ $value }}" @selected(old('term', $selected ?? null) === $value)>{{ $label }}</option>
        @endforeach
    </select>
    @isset($hint) <p id="term-hint" class="mt-1 text-xs text-slate-500">{{ $hint }}</p> @endisset
    @error('term') <p class="mt-2 text-sm text-rose-600">{{ $message }}</p> @enderror
</div>
