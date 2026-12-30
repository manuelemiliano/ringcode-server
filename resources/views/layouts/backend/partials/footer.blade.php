<!-- Footer -->
<footer class="kt-footer">
    <!-- Container -->
    <div class="kt-container-fixed">
        <div class="flex flex-col md:flex-row justify-center md:justify-between items-center gap-3 py-5">
            <div class="flex order-2 md:order-1 gap-2 font-normal text-sm">
                <span class="text-secondary-foreground">
                    {{ date('Y') }}&copy;
                </span>
                <a class="text-secondary-foreground hover:text-primary" href="{{ url('/') }}">
                    {{ $config['system_app_name'] ?? config('app.name') }} 
                    | {{ now()->format('H:i:s') }} <small class="text-muted">({{ auth()->user()->getConfig('zona_horaria') ?? 'UTC' }})</small> 
                    | {{ \Carbon\Carbon::now(config('app.timezone'))->format('H:i:s') }} <small class="text-muted">(Server)</small>
                </a>
            </div>
            <nav class="flex order-1 md:order-2 gap-4 font-normal text-sm text-secondary-foreground">
                <a class="hover:text-primary" target="_blank" href="https://github.com/activemediacdmx/Framedev12">
                    Node: {{ gethostname() }} | IP: {{ $_SERVER['SERVER_ADDR'] ?? 'N/A' }}
                </a>
            </nav>
        </div>
    </div>
    <!-- End of Container -->
</footer>
<!-- End of Footer -->