<?php

namespace MasterCore\PluginRuntime\Tests\Fixtures;

use RuntimeException;

/** Local, read-only Composer package mirror for isolated consumers; Composer performs all copies. */
final class OfflineComposerRepository
{
    /** @return array{type:string,url:string,options:array{symlink:bool,versions:array<string,string>}} */
    public static function installedVendorPathRepository(string $workspace): array
    {
        $path=$workspace.DIRECTORY_SEPARATOR.'vendor'.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json';
        if (!is_file($path)||is_link($path)) throw new RuntimeException('Installed package metadata is unavailable for the offline Composer fixture.');
        $installed=json_decode((string)file_get_contents($path),true,64,JSON_THROW_ON_ERROR);
        if (!is_array($installed)||!is_array($installed['packages']??null)) throw new RuntimeException('Installed package metadata is invalid for the offline Composer fixture.');
        $versions=[];
        foreach($installed['packages'] as $package) {
            if (!is_array($package)||!is_string($package['name']??null)||!is_string($package['version']??null)) throw new RuntimeException('Installed package metadata contains an invalid record.');
            if ($package['name']==='itassistance-bd/laravel-master-core-plugin-runtime') continue;
            $versions[$package['name']]=ltrim($package['version'],'v');
        }
        ksort($versions,SORT_STRING);
        return [
            'type'=>'path',
            'url'=>str_replace('\\','/',$workspace.'/vendor/*/*'),
            'options'=>['symlink'=>false,'versions'=>$versions],
        ];
    }

    /** Explicitly forbids Composer's implicit network repository in these fixtures. */
    public static function disablePackagist(): array
    {
        return ['packagist.org'=>false];
    }
}
