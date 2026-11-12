<?php

use App\Modules\Core\Providers\ModuleRegistryServiceProvider;
use App\Providers\AppServiceProvider;

return [
    AppServiceProvider::class,
    // Registers every module listed in config/modules.php
    ModuleRegistryServiceProvider::class,
];
