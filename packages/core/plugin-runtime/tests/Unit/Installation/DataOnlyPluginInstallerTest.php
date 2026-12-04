<?php

namespace MasterCore\PluginRuntime\Tests\Unit\Installation;

use MasterCore\PluginRuntime\Contracts\PublisherTrustStore;
use MasterCore\PluginRuntime\Installation\DataOnlyPluginInstaller;
use MasterCore\PluginRuntime\Installation\PluginInstallationRecoveryStatus;
use MasterCore\PluginRuntime\Installation\PluginInstallationState;
use MasterCore\PluginRuntime\Installation\PluginInstallationInventory;
use MasterCore\PluginRuntime\Manifest\PluginManifestValidator;
use MasterCore\PluginRuntime\Trust\PackageSignatureVerifier;
use MasterCore\PluginRuntime\Trust\PublisherKeyRecord;
use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use SplFileInfo;
use Symfony\Component\Process\Process;

final class DataOnlyPluginInstallerTest extends TestCase
{
    private string $root;
    private string $source;
    private string $store;
    private string $inventory;
    private string $vendor;
    private string $privateKey = '';
    private string $publicKey;

    protected function setUp(): void
    {
        if (! extension_loaded('openssl')) self::markTestSkipped('OpenSSL extension unavailable.');
        $this->root = sys_get_temp_dir().DIRECTORY_SEPARATOR.'plugin-install-'.bin2hex(random_bytes(8));
        $this->source = $this->root.DIRECTORY_SEPARATOR.'source';
        $this->store = $this->root.DIRECTORY_SEPARATOR.'store';
        $this->inventory = $this->root.DIRECTORY_SEPARATOR.'state'.DIRECTORY_SEPARATOR.'inventory.json';
        $this->vendor = $this->root.DIRECTORY_SEPARATOR.'host'.DIRECTORY_SEPARATOR.'vendor';
        mkdir($this->source, 0700, true);
        mkdir($this->vendor.DIRECTORY_SEPARATOR.'composer', 0700, true);
        file_put_contents($this->vendor.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json', json_encode(['packages'=>[['name'=>'laravel/framework','version'=>'v12.71.0']]], JSON_THROW_ON_ERROR));
        $opensslConfig = getenv('OPENSSL_CONF') ?: dirname(PHP_BINARY, 2).DIRECTORY_SEPARATOR.'apache'.DIRECTORY_SEPARATOR.'conf'.DIRECTORY_SEPARATOR.'openssl.cnf';
        if (! is_file($opensslConfig)) $opensslConfig = null;
        if ($opensslConfig !== null) putenv('OPENSSL_CONF='.$opensslConfig);
        $options = ['private_key_type'=>OPENSSL_KEYTYPE_RSA,'private_key_bits'=>2048];
        if ($opensslConfig !== null) $options['config'] = $opensslConfig;
        $key = openssl_pkey_new($options);
        self::assertNotFalse($key);
        self::assertTrue(openssl_pkey_export($key,$this->privateKey,null,$opensslConfig !== null ? ['config'=>$opensslConfig] : []));
        $this->publicKey = openssl_pkey_get_details($key)['key'];
        $this->writePackage('1.2.0');
    }

    protected function tearDown(): void
    {
        putenv('OPENSSL_CONF');
        if (! isset($this->root) || ! is_dir($this->root)) return;
        $target=realpath($this->root); $temp=realpath(sys_get_temp_dir());
        self::assertNotFalse($target); self::assertNotFalse($temp);
        self::assertStringStartsWith($temp.DIRECTORY_SEPARATOR,$target);
        self::assertStringStartsWith('plugin-install-',basename($target));
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($target,RecursiveDirectoryIterator::SKIP_DOTS),RecursiveIteratorIterator::CHILD_FIRST);
        foreach($iterator as $entry){ /** @var SplFileInfo $entry */ $entry->isDir()?rmdir($entry->getPathname()):unlink($entry->getPathname()); }
        rmdir($target);
    }

    public function test_signed_trusted_package_installs_inactive_and_repeat_is_idempotent(): void
    {
        $installer=$this->installer();
        $first=$installer->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame(PluginInstallationState::Installed,$first->state);
        self::assertFalse($first->activated);
        $state=json_decode((string)file_get_contents($this->inventory),true,32,JSON_THROW_ON_ERROR);
        $record=$state['packages']['com.acme/master-core-plugin-crm']['1.2.0'];
        self::assertSame('com.acme.crm',$record['plugin_id']);
        self::assertSame('installed',$record['state']);
        self::assertFalse($record['activated']);
        self::assertSame($this->hashTree($this->source),$record['sha256']);
        $freshInventory = new PluginInstallationInventory($this->inventory);
        self::assertSame('com.acme.crm', $freshInventory->all()[0]['plugin_id']);
        self::assertSame('com.acme/master-core-plugin-crm', $freshInventory->all()[0]['identity']);
        self::assertSame('1.2.0', $freshInventory->all()[0]['version']);
        self::assertFalse($freshInventory->all()[0]['activated']);
        $again=$installer->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame(PluginInstallationState::Installed,$again->state);
        self::assertTrue($again->idempotent);
        self::assertFalse($again->activated);
        self::assertSame(PluginInstallationRecoveryStatus::NotRequired,$again->recoveryStatus);
    }

    public function test_unknown_or_revoked_publishers_and_tampering_fail_closed(): void
    {
        $unknown=$this->installer(null);
        $pending=$unknown->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame(PluginInstallationState::TrustPending,$pending->state,$pending->reason ?? '');
        self::assertFileDoesNotExist($this->inventory);

        $revoked=$this->installer('revoked');
        self::assertSame(PluginInstallationState::ValidationFailed,$revoked->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->state);
        self::assertFileDoesNotExist($this->inventory);

        file_put_contents($this->source.DIRECTORY_SEPARATOR.'plugin.json','tampered');
        $executable=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame(PluginInstallationState::ValidationFailed,$executable->state,$executable->reason ?? '');
        self::assertFileDoesNotExist($this->inventory);
    }

    public function test_installation_still_rejects_catalogued_core_api_incompatible_package(): void
    {
        $this->writePackage('1.2.0', 'CRM', ['composer' => [], 'plugins' => []], '^2.0');
        $this->signSource();

        $result = $this->installer()->install($this->source, 'com.acme/master-core-plugin-crm', '1.2.0');

        self::assertSame(PluginInstallationState::ValidationFailed, $result->state);
        self::assertSame('api_incompatible', $result->reason);
        self::assertFileDoesNotExist($this->inventory);
        self::assertFileDoesNotExist($this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0'.DIRECTORY_SEPARATOR.'plugin.json');
    }

    public function test_identity_version_and_executable_content_rejections_leave_no_installed_record(): void
    {
        self::assertSame('package_identity_invalid',$this->installer()->install($this->source,'../escape','1.2.0')->reason);
        self::assertSame(PluginInstallationState::ValidationFailed,$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','2.0.0')->state);
        file_put_contents($this->source.DIRECTORY_SEPARATOR.'provider.php','<?php file_put_contents('.var_export($this->root.DIRECTORY_SEPARATOR.'executed',true).',"bad");');
        $this->signSource();
        self::assertSame(PluginInstallationState::ValidationFailed,$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->state);
        self::assertFileDoesNotExist($this->root.DIRECTORY_SEPARATOR.'executed');
        self::assertFileDoesNotExist($this->inventory);
    }

    public function test_existing_version_is_never_replaced_and_other_versions_conflict(): void
    {
        $installer=$this->installer();
        self::assertSame(PluginInstallationState::Installed,$installer->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->state);
        $this->writePackage('1.2.0','Tampered name');
        self::assertSame('duplicate_version_conflict',$installer->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->reason);
        $this->writePackage('2.0.0');
        self::assertSame('installed_version_conflict',$installer->install($this->source,'com.acme/master-core-plugin-crm','2.0.0')->reason);
        self::assertFileExists($this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0'.DIRECTORY_SEPARATOR.'plugin.json');
    }

    public function test_inventory_binding_mismatch_is_not_reconciled_or_overwritten(): void
    {
        $installer=$this->installer();
        self::assertSame(PluginInstallationState::Installed,$installer->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->state);
        $inventory=json_decode((string)file_get_contents($this->inventory),true,32,JSON_THROW_ON_ERROR);
        $inventory['packages']['com.acme/master-core-plugin-crm']['1.2.0']['plugin_id']='com.acme.other';
        $bytes=json_encode($inventory,JSON_THROW_ON_ERROR);
        file_put_contents($this->inventory,$bytes);

        $result=$installer->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');

        self::assertSame(PluginInstallationState::InstallationFailed,$result->state);
        self::assertSame('installation_inventory_content_mismatch',$result->reason);
        self::assertSame($bytes,file_get_contents($this->inventory));
    }

    public function test_missing_and_incompatible_composer_dependencies_are_rejected(): void
    {
        $this->writePackage('1.2.0','CRM',['composer'=>['acme/missing'=>'^1.0'],'plugins'=>[]]);
        $missing=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame('dependency_missing',$missing->reason);
        self::assertFileDoesNotExist($this->inventory);
        $this->writePackage('1.2.0','CRM',['composer'=>['laravel/framework'=>'^13.0'],'plugins'=>[]]);
        $incompatible=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame('dependency_incompatible',$incompatible->reason);
        self::assertFileDoesNotExist($this->inventory);
    }

    public function test_plugin_dependencies_use_installed_inventory_and_missing_entries_fail(): void
    {
        $this->writePackage('1.2.0','CRM',['composer'=>[],'plugins'=>['com.acme.base'=>'^1.0']]);
        self::assertSame('dependency_missing',$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->reason);
        if (!is_dir(dirname($this->inventory))) mkdir(dirname($this->inventory),0700,true);
        file_put_contents($this->inventory,json_encode(['schema_version'=>1,'packages'=>[
            'com.acme/master-core-plugin-base'=>['1.3.0'=>['plugin_id'=>'com.acme.base','version'=>'1.3.0','sha256'=>str_repeat('a',64),'publisher_id'=>'test-publisher','state'=>'installed','activated'=>false]],
        ]],JSON_THROW_ON_ERROR));
        self::assertSame(PluginInstallationState::Installed,$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0')->state);
    }

    public function test_invalid_structure_and_corrupt_inventory_are_detected_without_overwrite(): void
    {
        file_put_contents($this->source.DIRECTORY_SEPARATOR.'composer.json','{}');
        $invalid=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame('package_executable_metadata_forbidden',$invalid->reason);
        self::assertFileDoesNotExist($this->inventory);
        @unlink($this->source.DIRECTORY_SEPARATOR.'composer.json');
        file_put_contents(dirname($this->inventory).DIRECTORY_SEPARATOR.'inventory.json','not-json');
        $corrupt=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame('installation_inventory_invalid',$corrupt->reason);
        self::assertSame('not-json',file_get_contents($this->inventory));
    }

    public function test_partial_package_publish_recovers_inventory_idempotently(): void
    {
        $target=$this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0';
        mkdir($target,0700,true);
        foreach(scandir($this->source)?:[] as $name) if($name!=='.'&&$name!=='..') copy($this->source.DIRECTORY_SEPARATOR.$name,$target.DIRECTORY_SEPARATOR.$name);
        $recovered=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame(PluginInstallationState::Installed,$recovered->state);
        self::assertTrue($recovered->idempotent);
        self::assertSame(PluginInstallationRecoveryStatus::Recovered,$recovered->recoveryStatus);
        self::assertFileExists($this->inventory);
    }

    public function test_published_package_reports_recovery_required_when_inventory_lock_is_unavailable(): void
    {
        $lockPath=$this->inventory.'.lock';
        mkdir($lockPath,0700,true);

        $result=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');

        self::assertSame(PluginInstallationState::RecoveryRequired,$result->state);
        self::assertSame(PluginInstallationRecoveryStatus::Required,$result->recoveryStatus);
        self::assertSame('installation_inventory_write_failed',$result->reason);
        self::assertDirectoryExists($this->store.DIRECTORY_SEPARATOR.'com.acme'.DIRECTORY_SEPARATOR.'master-core-plugin-crm'.DIRECTORY_SEPARATOR.'1.2.0');
        self::assertFileDoesNotExist($this->inventory);

        rmdir($lockPath);
        $recovered=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');

        self::assertSame(PluginInstallationState::Installed,$recovered->state);
        self::assertTrue($recovered->idempotent);
        self::assertSame(PluginInstallationRecoveryStatus::Recovered,$recovered->recoveryStatus);
        self::assertFileExists($this->inventory);
    }

    public function test_oversized_file_is_rejected_with_no_installed_record(): void
    {
        mkdir($this->source.DIRECTORY_SEPARATOR.'resources',0700,true);
        file_put_contents($this->source.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'large.txt',str_repeat('x',2097153));
        $this->signSource();
        $result=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame('package_content_limit_exceeded',$result->reason);
        self::assertFileDoesNotExist($this->inventory);
        self::assertDirectoryDoesNotExist($this->store.DIRECTORY_SEPARATOR.'com.acme');
    }

    public function test_symlink_escape_is_rejected_when_supported(): void
    {
        mkdir($this->source.DIRECTORY_SEPARATOR.'resources',0700,true);
        $outside=$this->root.DIRECTORY_SEPARATOR.'outside.txt'; file_put_contents($outside,'outside');
        if (!@symlink($outside,$this->source.DIRECTORY_SEPARATOR.'resources'.DIRECTORY_SEPARATOR.'escape.txt')) self::markTestSkipped('This Windows filesystem does not permit creating a symlink.');
        $result=$this->installer()->install($this->source,'com.acme/master-core-plugin-crm','1.2.0');
        self::assertSame('package_symlink_forbidden',$result->reason);
        self::assertFileDoesNotExist($this->inventory);
        self::assertFileExists($outside);
    }

    public function test_concurrent_install_attempts_serialize_and_preserve_one_inventory_record(): void
    {
        $workspace=dirname(__DIR__,6);
        $configPath=$this->root.DIRECTORY_SEPARATOR.'worker-config.json';
        file_put_contents($configPath,json_encode([
            'bootstrap'=>$workspace.DIRECTORY_SEPARATOR.'packages/core/plugin-runtime/tests/bootstrap.php',
            'public_key'=>$this->publicKey,'source'=>$this->source,'store'=>$this->store,'inventory'=>$this->inventory,
            'installed_json'=>$this->vendor.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json','vendor'=>$this->vendor,
        ],JSON_THROW_ON_ERROR));
        $worker=$this->root.DIRECTORY_SEPARATOR.'install-worker.php';
        file_put_contents($worker, '<?php $c=json_decode(file_get_contents(getenv("PLUGIN_INSTALL_WORKER_CONFIG")),true,16,JSON_THROW_ON_ERROR); require $c["bootstrap"]; $trust=new class($c["public_key"]) implements \\MasterCore\\PluginRuntime\\Contracts\\PublisherTrustStore { public function __construct(private string $pem){} public function findKey(string $publisherId,string $keyId):?\\MasterCore\\PluginRuntime\\Trust\\PublisherKeyRecord{return new \\MasterCore\\PluginRuntime\\Trust\\PublisherKeyRecord("test-publisher","test-key",$this->pem);} }; $installer=new \\MasterCore\\PluginRuntime\\Installation\\DataOnlyPluginInstaller(new \\MasterCore\\PluginRuntime\\Manifest\\PluginManifestValidator(),new \\MasterCore\\PluginRuntime\\Trust\\PackageSignatureVerifier($trust),$c["store"],$c["inventory"],$c["installed_json"],$c["vendor"]); $r=$installer->install($c["source"],"com.acme/master-core-plugin-crm","1.2.0"); echo json_encode(["state"=>$r->state->value,"idempotent"=>$r->idempotent,"reason"=>$r->reason],JSON_THROW_ON_ERROR);');
        $env=['PLUGIN_INSTALL_WORKER_CONFIG'=>$configPath];
        $first=new Process([PHP_BINARY,$worker],$this->root,$env,null,60);
        $second=new Process([PHP_BINARY,$worker],$this->root,$env,null,60);
        $first->start(); $second->start();
        $first->wait(); $second->wait();
        self::assertTrue($first->isSuccessful(),$first->getErrorOutput());
        self::assertTrue($second->isSuccessful(),$second->getErrorOutput());
        try {
            $results=[json_decode($first->getOutput(),true,16,JSON_THROW_ON_ERROR),json_decode($second->getOutput(),true,16,JSON_THROW_ON_ERROR)];
        } catch (\JsonException $exception) {
            self::fail('Installer worker returned invalid JSON: '.$exception->getMessage().'; first stdout='.var_export($first->getOutput(),true).'; first stderr='.var_export($first->getErrorOutput(),true).'; second stdout='.var_export($second->getOutput(),true).'; second stderr='.var_export($second->getErrorOutput(),true));
        }
        self::assertSame(['installed','installed'],array_column($results,'state'));
        self::assertCount(1,array_filter($results,static fn(array $result):bool=>$result['idempotent']));
        $inventory=json_decode((string)file_get_contents($this->inventory),true,32,JSON_THROW_ON_ERROR);
        self::assertCount(1,$inventory['packages']['com.acme/master-core-plugin-crm']);
        self::assertFalse($inventory['packages']['com.acme/master-core-plugin-crm']['1.2.0']['activated']);
    }

    private function installer(?string $status='active'): DataOnlyPluginInstaller
    {
        $trust=new class($this->publicKey,$status) implements PublisherTrustStore {
            public function __construct(private string $pem,private ?string $status){}
            public function findKey(string $publisherId,string $keyId): ?PublisherKeyRecord
            { return $this->status===null?null:new PublisherKeyRecord('test-publisher','test-key',$this->pem,$this->status,'active'); }
        };
        return new DataOnlyPluginInstaller(new PluginManifestValidator(),new PackageSignatureVerifier($trust),$this->store,$this->inventory,$this->vendor.DIRECTORY_SEPARATOR.'composer'.DIRECTORY_SEPARATOR.'installed.json',$this->vendor);
    }

    private function writePackage(string $version,string $name='CRM',array $dependencies=['composer'=>[],'plugins'=>[]],string $coreApi='^1.0'): void
    {
        $manifest=['schema_version'=>1,'id'=>'com.acme.crm','name'=>$name,'version'=>$version,'core_api'=>$coreApi,'dependencies'=>$dependencies,'permissions'=>[],'resources'=>['files'=>[]]];
        file_put_contents($this->source.DIRECTORY_SEPARATOR.'plugin.json',json_encode($manifest,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
        $this->signSource();
    }

    private function signSource(): void
    {
        $files=[];
        $iterator=new RecursiveIteratorIterator(new RecursiveDirectoryIterator($this->source,RecursiveDirectoryIterator::SKIP_DOTS));
        foreach($iterator as $entry) if($entry->isFile()) $files[]=str_replace('\\','/',substr($entry->getPathname(),strlen($this->source)+1));
        $version=json_decode((string)file_get_contents($this->source.DIRECTORY_SEPARATOR.'plugin.json'),true,16,JSON_THROW_ON_ERROR)['version'];
        $payload=PackageSignatureVerifier::canonicalSigningPayload($this->source,'com.acme/master-core-plugin-crm',$version,$files,'test-publisher','test-key');
        self::assertTrue(openssl_sign($payload,$signature,$this->privateKey,OPENSSL_ALGO_SHA256));
        file_put_contents($this->source.DIRECTORY_SEPARATOR.PackageSignatureVerifier::SIDECAR,json_encode(['schema_version'=>1,'algorithm'=>PackageSignatureVerifier::ALGORITHM,'publisher_id'=>'test-publisher','key_id'=>'test-key','signature'=>base64_encode($signature)],JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }

    private function hashTree(string $root): string
    {
        $rows=[]; foreach(scandir($root)?:[] as $name) if($name!=='.'&&$name!=='..') $rows[$name]=hash_file('sha256',$root.DIRECTORY_SEPARATOR.$name); ksort($rows);
        return hash('sha256',json_encode($rows,JSON_UNESCAPED_SLASHES|JSON_THROW_ON_ERROR));
    }
}
