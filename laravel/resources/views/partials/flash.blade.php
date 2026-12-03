@if (session('error'))
    <div class="alert alert-error" role="alert">
        <div>
            <div class="alert-title">{{ session('error') }}</div>
            @if (session('error_list'))
                <ul>@foreach (session('error_list') as $e)<li>{{ $e }}</li>@endforeach</ul>
            @endif
        </div>
    </div>
@endif
@if (session('success'))
    <div class="alert alert-success" role="status"><div><div class="alert-title">{{ session('success') }}</div>@if (session('success_note'))<div class="muted">{{ session('success_note') }}</div>@endif</div></div>
@endif
@if (session('info'))
    <div class="alert alert-info" role="status"><div>{!! nl2br(e(session('info'))) !!}</div></div>
@endif
