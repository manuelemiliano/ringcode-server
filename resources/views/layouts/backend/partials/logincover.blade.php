@php($loginCovers = app(\App\Services\Branding\LoginCoverService::class)->urls())
<style>
.dark .branded-bg {
    background-image: url('{{ $loginCovers['dark'] }}');
    background-size: cover;
    background-position: center 15%;
    background-repeat: no-repeat;
}

.branded-bg {
    background-image: url('{{ $loginCovers['light'] }}');
    background-size: cover;
    background-position: center;
    background-repeat: no-repeat;
}
</style>