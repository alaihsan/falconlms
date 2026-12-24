<?php

namespace App\Addons\H5p\Library;

final class FileStorage extends \H5PDefaultStorage
{
    public function __construct(private readonly string $directory)
    {
        parent::__construct($directory);
    }

    /**
     * The editor passes the whole library, the core passes its three parts.
     *
     * @param  string|array<string, mixed>  $machineName
     * @param  int|null  $majorVersion
     * @param  int|null  $minorVersion
     */
    public function getUpgradeScript($machineName, $majorVersion = null, $minorVersion = null): ?string
    {
        $folder = is_array($machineName)
            ? "{$machineName['machineName']}-{$machineName['majorVersion']}.{$machineName['minorVersion']}"
            : "{$machineName}-{$majorVersion}.{$minorVersion}";
        $path = "/libraries/{$folder}/upgrades.js";

        return is_file($this->directory.$path) ? $path : null;
    }
}
