@props(['name', 'label', 'value' => null, 'type' => 'text', 'options' => null, 'placeholder' => '', 'required' => false, 'wide' => false, 'hint' => null, 'blank' => null])

<label class="block {{ $wide ? 'md:col-span-2' : '' }}">
    <span class="mb-1.5 block text-sm font-medium text-ink-700">{{ $label }}@if ($required) <span class="text-critical-600">*</span>@endif</span>
    @php($current = old($name, $value))
    @if ($options !== null)
        <select name="{{ $name }}" @required($required) class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
            @if ($blank !== null)<option value="">{{ $blank }}</option>@endif
            @foreach ($options as $optionValue => $optionLabel)
                <option value="{{ $optionValue }}" @selected((string) $current === (string) $optionValue)>{{ $optionLabel }}</option>
            @endforeach
        </select>
    @elseif ($type === 'textarea')
        <textarea name="{{ $name }}" rows="3" placeholder="{{ $placeholder }}" class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">{{ $current }}</textarea>
    @elseif ($type === 'checkbox')
        <input type="hidden" name="{{ $name }}" value="0">
        <input type="checkbox" name="{{ $name }}" value="1" @checked((bool) $current) class="rounded border-ink-300">
    @else
        <input type="{{ $type }}" name="{{ $name }}" value="{{ $type === 'password' ? '' : $current }}" placeholder="{{ $placeholder }}" @required($required) class="w-full rounded-xl border border-ink-200 bg-white px-3 py-2.5 text-sm text-ink-800 placeholder:text-ink-400 focus:border-brand-600 focus:outline-none focus:ring-2 focus:ring-accent-300/60">
    @endif
    @if ($hint)<span class="mt-1 block text-xs text-ink-500">{{ $hint }}</span>@endif
    @error($name)<span class="mt-1 block text-xs text-critical-600">{{ $message }}</span>@enderror
</label>
