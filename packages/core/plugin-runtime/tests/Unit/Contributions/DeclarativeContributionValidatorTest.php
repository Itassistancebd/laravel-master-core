<?php
namespace MasterCore\PluginRuntime\Tests\Unit\Contributions;
use MasterCore\PluginRuntime\Contributions\DeclarativeContributionValidator;
use PHPUnit\Framework\TestCase;
final class DeclarativeContributionValidatorTest extends TestCase
{
    public function test_only_owned_safe_declarative_contributions_are_accepted(): void
    {
        $validator=new DeclarativeContributionValidator();
        self::assertTrue($validator->validate([['type'=>'navigation','id'=>'com.acme.crm.home','label'=>'CRM','route'=>'core.dashboard']], 'com.acme.crm')['valid']);
        self::assertFalse($validator->validate([['type'=>'arbitrary','id'=>'com.acme.crm.x','label'=>'X']], 'com.acme.crm')['valid']);
        self::assertFalse($validator->validate([['type'=>'navigation','id'=>'com.acme.crm.x','label'=>'<script>x</script>']], 'com.acme.crm')['valid']);
        self::assertFalse($validator->validate([['type'=>'navigation','id'=>'other.x','label'=>'X']], 'com.acme.crm')['valid']);
        self::assertTrue($validator->validate([['type'=>'settings','id'=>'com.acme.crm.settings','label'=>'CRM settings','settings_key'=>'com.acme.crm.endpoint']], 'com.acme.crm')['valid']);
        self::assertTrue($validator->validate([['type'=>'permission','id'=>'com.acme.crm.read','label'=>'Read CRM','permission'=>'com.acme.crm.read']], 'com.acme.crm')['valid']);
        self::assertTrue($validator->validate([['type'=>'dashboard','id'=>'com.acme.crm.widget','label'=>'CRM','description'=>'CRM summary']], 'com.acme.crm')['valid']);
        self::assertFalse($validator->validate([['type'=>'navigation','id'=>'com.acme.crm.bad','label'=>'Bad','route'=>'javascript:alert(1)']], 'com.acme.crm')['valid']);
        self::assertFalse($validator->validate([['type'=>'settings','id'=>'com.acme.crm.settings','label'=>'Settings','settings_key'=>'other.secret']], 'com.acme.crm')['valid']);
        self::assertFalse($validator->validate([['type'=>'navigation','id'=>'com.acme.crm.call','label'=>'Call','route'=>'core.home','callback'=>'Plugin::run']], 'com.acme.crm')['valid']);
    }

    public function test_duplicate_canonical_contribution_ids_within_one_plugin_are_rejected(): void
    {
        $items=[
            ['type'=>'navigation','id'=>'com.acme.crm.home','label'=>'Home','route'=>'core.home'],
            ['type'=>'admin_menu','id'=>'com.acme.crm.home','label'=>'Duplicate','route'=>'core.other'],
        ];

        $result=(new DeclarativeContributionValidator())->validate($items,'com.acme.crm');

        self::assertFalse($result['valid']);
        self::assertSame(['contribution_identity_duplicate'],$result['errors']);
        self::assertCount(1,$result['items']);
    }

    public function test_permission_contributions_must_reference_a_declared_plugin_permission(): void
    {
        $items=[['type'=>'permission','id'=>'com.acme.crm.read','label'=>'Read CRM','permission'=>'com.acme.crm.read']];

        self::assertTrue((new DeclarativeContributionValidator())->validate($items,'com.acme.crm',['com.acme.crm.read'])['valid']);
        self::assertFalse((new DeclarativeContributionValidator())->validate($items,'com.acme.crm',[])['valid']);
    }
}
