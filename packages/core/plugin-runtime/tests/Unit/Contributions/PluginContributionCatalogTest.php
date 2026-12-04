<?php
namespace MasterCore\PluginRuntime\Tests\Unit\Contributions;
use MasterCore\PluginRuntime\Contributions\PluginContributionCatalog;
use MasterCore\PluginRuntime\Data\PluginDescriptor;
use MasterCore\PluginRuntime\Data\PluginManifest;
use PHPUnit\Framework\TestCase;
final class PluginContributionCatalogTest extends TestCase
{
    public function test_catalog_returns_only_core_validated_inactive_declarations_in_stable_order(): void
    {
        $manifest=new PluginManifest(1,'com.acme.crm','CRM',null,'1.0.0','^1.0',[],[],[],null,[
            ['type'=>'navigation','id'=>'com.acme.crm.z','label'=>'Z','route'=>'core.z','order'=>5],
            ['type'=>'navigation','id'=>'com.acme.crm.a','label'=>'A','route'=>'core.a','order'=>1],
        ]);
        $descriptor=new PluginDescriptor($manifest,'com.acme/master-core-plugin-crm','1.0.0','C:/fake',str_repeat('a',64),[]);
        $result=(new PluginContributionCatalog())->all([$descriptor]);
        self::assertSame(['com.acme.crm.a','com.acme.crm.z'],array_column($result,'id'));
        self::assertSame('inactive',$descriptor->status);
        self::assertSame('core.a',$result[0]['definition']['route']);
    }

    public function test_catalog_revalidates_definitions(): void
    {
        $bad=new PluginDescriptor(new PluginManifest(1,'com.acme.crm','CRM',null,'1.0.0','^1.0',[],[],[],null,[['type'=>'navigation','id'=>'com.acme.crm.x','label'=>'X','route'=>'https://unsafe']]),'com.acme/master-core-plugin-crm','1.0.0','C:/fake',str_repeat('a',64),[]);
        try { (new PluginContributionCatalog())->all([$bad]); self::fail('Expected unsafe declaration rejection.'); }
        catch (\MasterCore\PluginRuntime\Exceptions\PluginValidationException $exception) { self::assertSame('contribution_invalid',$exception->errorCode); }
    }

    public function test_catalog_rejects_duplicate_contribution_ids(): void
    {
        $items=[['type'=>'navigation','id'=>'com.acme.crm.x','label'=>'X','route'=>'core.x']];
        $first=new PluginDescriptor(new PluginManifest(1,'com.acme.crm','CRM',null,'1.0.0','^1.0',[],[],[],null,$items),'com.acme/master-core-plugin-crm','1.0.0','C:/one',str_repeat('a',64),[]);
        $second=new PluginDescriptor(new PluginManifest(1,'com.acme.crm','CRM',null,'1.0.1','^1.0',[],[],[],null,$items),'com.acme/master-core-plugin-crm','1.0.1','C:/two',str_repeat('b',64),[]);
        try { (new PluginContributionCatalog())->all([$first,$second]); self::fail('Expected duplicate declaration rejection.'); }
        catch (\MasterCore\PluginRuntime\Exceptions\PluginValidationException $exception) { self::assertSame('duplicate_plugin_id',$exception->errorCode); }
    }

    public function test_catalog_revalidates_permission_requirements_against_plugin_manifest(): void
    {
        $manifest=new PluginManifest(1,'com.acme.crm','CRM',null,'1.0.0','^1.0',[],[],[],null,[
            ['type'=>'permission','id'=>'com.acme.crm.read','label'=>'Read CRM','permission'=>'com.acme.crm.read'],
        ]);
        $descriptor=new PluginDescriptor($manifest,'com.acme/master-core-plugin-crm','1.0.0','C:/fake',str_repeat('a',64),[]);

        try { (new PluginContributionCatalog())->all([$descriptor]); self::fail('Expected undeclared permission rejection.'); }
        catch (\MasterCore\PluginRuntime\Exceptions\PluginValidationException $exception) { self::assertSame('contribution_invalid',$exception->errorCode); }
    }
}
