<?php
namespace MasterCore\PluginRuntime\Tests\Unit\Configuration;
use MasterCore\PluginRuntime\Configuration\PluginConfigurationValidator;
use PHPUnit\Framework\TestCase;
final class PluginConfigurationValidatorTest extends TestCase
{
    public function test_defaults_types_unknown_fields_and_secret_redaction(): void
    {
        $validator=new PluginConfigurationValidator(); $schema=['endpoint'=>['type'=>'string','default'=>'https://example.test'],'token'=>['type'=>'string','sensitive'=>true]];
        $result=$validator->validate($schema,['token'=>'secret']); self::assertTrue($result['valid']); self::assertSame('https://example.test',$result['data']['endpoint']);
        self::assertSame('[REDACTED]',$validator->redact($result['data'],$schema)['token']);
        self::assertFalse($validator->validate($schema,['token'=>42,'extra'=>true])['valid']);
        self::assertFalse($validator->validate($schema,['token'=>str_repeat('x',65537)])['valid']);
        self::assertFalse($validator->validateVersioned(['schema_version'=>2,'data'=>[]],1,$schema)['valid']);
        self::assertSame('schema_version_unsupported',$validator->validateVersioned(['schema_version'=>2,'data'=>[]],1,$schema)['errors'][0]['reason']);
    }
}
