<div>
    <label for="danea-code" class="mb-1.5 block text-sm font-medium text-ink-700">Codice Danea</label>
    <input
        type="text" id="danea-code" name="danea_code" maxlength="50"
        value="{{ old('danea_code', \Modules\DaneaSync\Support\DaneaLink::of($customer)?->external_code) }}"
        placeholder="Sync automatico da Danea"
        @error('danea_code') aria-invalid="true" aria-describedby="danea-code-error" @enderror
        class="w-full rounded-xl border border-ink-200 px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 transition focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60"
    />
    @error('danea_code')<p id="danea-code-error" class="mt-1 text-xs text-critical-600">{{ $message }}</p>@enderror
</div>
