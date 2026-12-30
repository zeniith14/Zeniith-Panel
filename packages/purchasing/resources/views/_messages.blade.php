@if (session('status'))<div role="status" class="rounded-xl border border-success-200 bg-success-50 p-3 text-sm text-success-800">{{ session('status') }}</div>@endif
@if ($errors->any())<div role="alert" class="rounded-xl border border-danger-200 bg-danger-50 p-3 text-sm text-danger-800">{{ $errors->first() }}</div>@endif
