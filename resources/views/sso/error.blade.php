
<div style="text-align:center;padding:3rem">
    <h2>Error de acceso SSO</h2>
    @if(session('errors'))
        <p style="color:red">{{ session('errors')->first('sso') }}</p>
    @endif
    <a href="{{ route('sso.client.login') }}">Intentar de nuevo</a>
</div>
