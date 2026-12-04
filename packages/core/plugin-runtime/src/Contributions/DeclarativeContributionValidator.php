<?php

namespace MasterCore\PluginRuntime\Contributions;

/** Closed, bounded, non-executable Core contribution schemas. */
final class DeclarativeContributionValidator
{
    private const TYPES = ['navigation','admin_menu','settings','permission','dashboard'];
    /** @return array{valid:bool,items:list<array>,errors:list<string>} */
    public function validate(array $items, string $pluginId, ?array $declaredPermissions = null): array
    {
        $errors=[]; $accepted=[]; $seenIds=[];
        if (count($items)>100) return ['valid'=>false,'items'=>[],'errors'=>['contribution_limit_exceeded']];
        $encoded=json_encode($items,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
        if (!is_string($encoded)||strlen($encoded)>32768) return ['valid'=>false,'items'=>[],'errors'=>['contribution_limit_exceeded']];
        foreach ($items as $item) {
            if (!is_array($item) || !in_array($item['type']??null,self::TYPES,true)) { $errors[]='contribution_type_invalid'; continue; }
            $type=$item['type'];
            $allowed=match($type) {
                'navigation','admin_menu'=>['type','id','label','description','route','icon','order','permission'],
                'settings'=>['type','id','label','description','settings_key','order','permission'],
                'permission'=>['type','id','label','description','permission'],
                'dashboard'=>['type','id','label','description','order'],
            };
            if (array_diff(array_keys($item),$allowed)!==[] || !isset($item['id'],$item['label'])) { $errors[]='contribution_field_invalid'; continue; }
            $id=$item['id']??null; $label=$item['label']??null;
            if (!is_string($id)||!preg_match('/^[a-z0-9][a-z0-9._-]{0,100}$/D',$id)||!str_starts_with($id,$pluginId.'.')||!is_string($label)||trim($label)===''||strlen($label)>120) { $errors[]='contribution_ownership_or_label_invalid'; continue; }
            if (isset($item['description'])&&(!is_string($item['description'])||strlen($item['description'])>256||preg_match('/[\x00-\x1F\x7F]/',$item['description']))) { $errors[]='contribution_description_invalid'; continue; }
            if (isset($item['order'])&&(!is_int($item['order'])||$item['order']<0||$item['order']>10000)) { $errors[]='contribution_order_invalid'; continue; }
            if (in_array($type,['navigation','admin_menu'],true) && (!is_string($item['route']??null)||!preg_match('/^[A-Za-z0-9_.:-]{1,120}$/D',$item['route']))) { $errors[]='contribution_route_invalid'; continue; }
            if ($type==='settings' && (!is_string($item['settings_key']??null)||!str_starts_with($item['settings_key'],$pluginId.'.'))) { $errors[]='contribution_settings_ownership_invalid'; continue; }
            if ($type==='permission' && (!is_string($item['permission']??null)||!str_starts_with($item['permission'],$pluginId.'.'))) { $errors[]='contribution_permission_ownership_invalid'; continue; }
            if (isset($item['permission']) && (!is_string($item['permission']) || !str_starts_with($item['permission'],$pluginId.'.') || ($declaredPermissions !== null && !in_array($item['permission'],$declaredPermissions,true)))) { $errors[]='contribution_permission_ownership_invalid'; continue; }
            if ($type==='dashboard' && (!is_string($item['description']??null)||trim($item['description'])==='')) { $errors[]='contribution_dashboard_invalid'; continue; }
            if (isset($item['icon']) && (!is_string($item['icon'])||!preg_match('/^[a-z0-9-]{1,64}$/D',$item['icon']))) { $errors[]='contribution_icon_invalid'; continue; }
            $json=json_encode($item,JSON_UNESCAPED_UNICODE|JSON_UNESCAPED_SLASHES);
            if (!is_string($json)||strlen($json)>8192) { $errors[]='contribution_too_large'; continue; }
            if (preg_match('/<\/?[a-z!][^>]*>|javascript:|on[a-z]+\s*=/i',$json)) { $errors[]='contribution_markup_forbidden'; continue; }
            foreach (['callback','class','handler','html','javascript','php','script'] as $forbidden) if (array_key_exists($forbidden,$item)) { $errors[]='contribution_executable_field_forbidden'; continue 2; }
            if (isset($seenIds[$id])) { $errors[]='contribution_identity_duplicate'; continue; }
            $seenIds[$id]=true;
            $accepted[]=$item;
        }
        return ['valid'=>$errors===[],'items'=>$accepted,'errors'=>$errors];
    }
}
