<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{

    protected $commands = [
        \App\Console\Commands\ActualizarSaldoCreditoAdicional::class,
    ];

    /**
     * Define the application's command schedule.
     *
     * @param  \Illuminate\Console\Scheduling\Schedule  $schedule
     * @return void
     */
    protected function schedule(Schedule $schedule)
    {
        // $schedule->command('inspire')->hourly();
        $schedule->command('creditos:aplicar-cuota-diaria')
        ->dailyAt('00:00')
        ->timezone('America/Lima') // ¡Añade esta línea!
        ->appendOutputTo(storage_path('logs/cuota-diaria.log'));
        
    }


    protected $routeMiddleware = [

        'check.ruta.access' => \App\Http\Middleware\CheckRutaAccess::class,
    ];

    /**
     * Register the commands for the application.
     *
     * @return void
     */
    protected function commands()
    {
        $this->load(__DIR__.'/Commands');


        require base_path('routes/console.php');
    }
}
