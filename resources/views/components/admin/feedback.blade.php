@if (session('status'))
    <div class="alert alert-success tableleaf-feedback" role="status">{{ session('status') }}</div>
@endif

@if ($errors->any())
    <div class="alert alert-danger tableleaf-feedback" role="alert">
        <p class="mb-1">Review the following before continuing:</p>
        <ul class="mb-0">@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
