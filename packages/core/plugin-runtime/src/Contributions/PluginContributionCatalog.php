<?php

namespace MasterCore\PluginRuntime\Contributions;

use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Exceptions\PluginValidationException;
use MasterCore\PluginRuntime\Manifest\ManifestErrorCode;

/** Core-owned projection of validated declarations. It does not render or execute them. */
final readonly class PluginContributionCatalog
{
    public function __construct(private DeclarativeContributionValidator $validator = new DeclarativeContributionValidator()) {}

    /** @param list<PluginDescriptor> $descriptors @return list<array{plugin_id:string,type:string,id:string,label:string,definition:array}> */
    public function all(array $descriptors): array
    {
        $result=[]; $seen=[];
        foreach ($descriptors as $descriptor) {
            if (!$descriptor instanceof PluginDescriptor || $descriptor->status !== 'inactive') throw new PluginValidationException(ManifestErrorCode::MANIFEST_FIELD_INVALID);
            $validated=$this->validator->validate(
                $descriptor->manifest->contributions,
                $descriptor->manifest->id,
                array_keys($descriptor->manifest->permissions),
            );
            if (!$validated['valid']) throw new PluginValidationException(ManifestErrorCode::CONTRIBUTION_INVALID);
            foreach ($validated['items'] as $item) {
                if (isset($seen[$item['id']])) throw new PluginValidationException(ManifestErrorCode::DUPLICATE_PLUGIN_ID);
                $seen[$item['id']]=true;
                $result[]=['plugin_id'=>$descriptor->manifest->id,'type'=>$item['type'],'id'=>$item['id'],'label'=>$item['label'],'definition'=>$item];
            }
        }
        usort($result,static fn(array $a,array $b):int=>[$a['type'],$a['definition']['order']??0,$a['id']]<=>[$b['type'],$b['definition']['order']??0,$b['id']]);
        return $result;
    }
}
