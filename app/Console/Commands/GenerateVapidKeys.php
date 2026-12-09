<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Minishlink\WebPush\VAPID;

class GenerateVapidKeys extends Command
{
    protected $signature = 'push:vapid-keys';

    protected $description = 'Genera las claves para las notificaciones en el móvil (Web Push)';

    public function handle(): int
    {
        $keys = VAPID::createVapidKeys();

        $this->line('Añade estas variables a las del entorno en Laravel Cloud:');
        $this->newLine();
        $this->line('VAPID_PUBLIC_KEY='.$keys['publicKey']);
        $this->line('VAPID_PRIVATE_KEY='.$keys['privateKey']);
        $this->newLine();
        $this->warn('Genéralas una sola vez: si cambian, los móviles tendrán que volver a activar los avisos.');

        return self::SUCCESS;
    }
}
