@if (session('status'))
    <p class="workspace-feedback workspace-feedback-success" role="status">{{ session('status') }}</p>
@endif
@if ($errors->any())
    <div class="workspace-feedback workspace-feedback-error" role="alert">
        <p>Review the following before continuing:</p>
        <ul>@foreach ($errors->all() as $error)<li>{{ $error }}</li>@endforeach</ul>
    </div>
@endif
