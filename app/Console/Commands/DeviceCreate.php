<?php

namespace App\Console\Commands;

use App\Models\Device;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('device:create {name : Human-readable appliance name}')]
#[Description('Create a Device (tenant) and issue a Sanctum token, printed once.')]
class DeviceCreate extends Command
{
    /**
     * Phase-1 token bootstrap (no UI). The plain-text token is printed on the
     * final line so it can be captured with `... | tail -1`.
     */
    public function handle(): int
    {
        $device = Device::create(['name' => $this->argument('name')]);

        $token = $device->createToken($device->name)->plainTextToken;

        $this->info("Device #{$device->id} \"{$device->name}\" created. Token (shown once):");
        $this->line($token);

        return self::SUCCESS;
    }
}
