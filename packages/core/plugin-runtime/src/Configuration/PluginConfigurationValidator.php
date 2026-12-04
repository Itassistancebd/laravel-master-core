<?php

namespace MasterCore\PluginRuntime\Configuration;

/** Validates declarative JSON configuration without invoking plugin code. */
final class PluginConfigurationValidator
{
    /** @return array{valid:bool,data:array,errors:list<array{path:string,reason:string}>} */
    public function validateVersioned(array $document, int $expectedVersion, array $schema): array
    {
        if (($document['schema_version'] ?? null) !== $expectedVersion || ! is_array($document['data'] ?? null)) {
            return ['valid'=>false,'data'=>[],'errors'=>[['path'=>'schema_version','reason'=>'schema_version_unsupported']]];
        }
        return $this->validate($schema,$document['data']);
    }

    /** @return array{valid:bool,data:array,errors:list<array{path:string,reason:string}>} */
    public function validate(array $schema, array $input, bool $enforceRequired = true, bool $allowSensitiveValues = true): array
    {
        $errors = []; $output = [];
        foreach ($this->validateSchema($schema) as $error) $errors[]=$error;
        if ($errors !== []) return ['valid'=>false,'data'=>[],'errors'=>$errors];
        foreach ($schema as $key => $definition) {
            if (! is_string($key) || ! is_array($definition) || ! in_array($definition['type'] ?? null, ['string','integer','number','boolean'], true)) { $errors[]=['path'=>(string)$key,'reason'=>'schema_invalid']; continue; }
            $value = array_key_exists($key,$input) ? $input[$key] : ($definition['default'] ?? null);
            if (! array_key_exists($key,$input) && ! array_key_exists('default',$definition)) { if ($enforceRequired && ($definition['required'] ?? false) === true) $errors[]=['path'=>$key,'reason'=>'required']; continue; }
            if (!$allowSensitiveValues && ($definition['sensitive']??false)===true && array_key_exists($key,$input)) { $errors[]=['path'=>$key,'reason'=>'sensitive_value_embedded']; continue; }
            $type = $definition['type']; $valid = match ($type) { 'string'=>is_string($value), 'integer'=>is_int($value), 'number'=>is_int($value)||is_float($value), 'boolean'=>is_bool($value) };
            if (! $valid) { $errors[]=['path'=>$key,'reason'=>'type_mismatch']; continue; }
            if (is_string($value) && strlen($value) > min(65536, max(0,(int)($definition['max_length'] ?? 4096)))) { $errors[]=['path'=>$key,'reason'=>'value_too_large']; continue; }
            $output[$key]=$value;
        }
        foreach ($input as $key=>$_) if (! array_key_exists((string)$key,$schema)) $errors[]=['path'=>(string)$key,'reason'=>'unknown_field'];
        return ['valid'=>$errors===[],'data'=>$output,'errors'=>$errors];
    }

    /** @return list<array{path:string,reason:string}> */
    public function validateSchema(array $schema): array
    {
        $errors=[];
        if (count($schema)>128) return [['path'=>'','reason'=>'schema_too_large']];
        foreach ($schema as $key=>$definition) {
            if (!is_string($key)||!preg_match('/^[a-z][a-z0-9_]{0,63}$/D',$key)||!is_array($definition)) { $errors[]=['path'=>(string)$key,'reason'=>'schema_invalid']; continue; }
            $allowed=['type','default','required','sensitive','max_length'];
            if (array_diff(array_keys($definition),$allowed)!==[] || !in_array($definition['type']??null,['string','integer','number','boolean'],true)) { $errors[]=['path'=>$key,'reason'=>'schema_invalid']; continue; }
            foreach (['required','sensitive'] as $flag) if (isset($definition[$flag])&&!is_bool($definition[$flag])) $errors[]=['path'=>$key,'reason'=>'schema_invalid'];
            if (isset($definition['max_length'])&&(!is_int($definition['max_length'])||$definition['max_length']<1||$definition['max_length']>4096||$definition['type']!=='string')) $errors[]=['path'=>$key,'reason'=>'schema_invalid'];
            if (($definition['sensitive']??false)===true&&array_key_exists('default',$definition)) $errors[]=['path'=>$key,'reason'=>'sensitive_default_forbidden'];
            if (array_key_exists('default',$definition)) {
                $default=$definition['default'];
                $valid=match($definition['type']) { 'string'=>is_string($default),'integer'=>is_int($default),'number'=>is_int($default)||is_float($default),'boolean'=>is_bool($default) };
                if (!$valid) $errors[]=['path'=>$key,'reason'=>'default_type_mismatch'];
                if (is_string($default)&&strlen($default)>min(4096,max(0,(int)($definition['max_length']??4096)))) $errors[]=['path'=>$key,'reason'=>'default_too_large'];
            }
        }
        return $errors;
    }

    /** Secrets are removed from any outward-facing configuration view. */
    public function redact(array $data, array $schema): array
    {
        foreach ($schema as $key=>$definition) if (($definition['sensitive'] ?? false) === true && array_key_exists($key,$data)) $data[$key]='[REDACTED]';
        return $data;
    }
}
