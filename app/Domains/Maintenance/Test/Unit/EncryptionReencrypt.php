<?php declare(strict_types=1);

namespace App\Domains\Maintenance\Test\Unit;

use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Domains\App\Model\App as AppModel;
use App\Domains\File\Model\File as FileModel;
use App\Domains\Maintenance\Command\EncryptionReencrypt as Command;
use App\Domains\User\Model\User as UserModel;

class EncryptionReencrypt extends UnitAbstract
{
    /**
     * @return void
     */
    public function testReencryptFromPublicKeySuccess(): void
    {
        Storage::fake('private');

        $oldKey = Command::PUBLIC_DEFAULT_APP_KEY;
        $newKey = 'base64:'.base64_encode(random_bytes(32));

        $oldEncrypter = new Encrypter($this->decodeKey($oldKey), 'AES-256-CBC');
        $newEncrypter = new Encrypter($this->decodeKey($newKey), 'AES-256-CBC');

        $user = $this->factoryCreate(UserModel::class);
        $plainPayload = json_encode(['user' => 'alice', 'password' => 's3cr3t-pass']);
        $plainFile = "binary\x00attachment-bytes";

        $app = AppModel::create([
            'type' => 'website',
            'name' => 'Example App',
            'payload' => $oldEncrypter->encryptString($plainPayload),
            'shared' => false,
            'editable' => false,
            'archived' => false,
            'user_id' => $user->id,
        ]);

        $filePath = 'test/attachment.bin';
        Storage::disk('private')->put($filePath, $oldEncrypter->encrypt($plainFile));

        $file = FileModel::create([
            'name' => 'attachment.bin',
            'path' => $filePath,
            'app_id' => $app->id,
            'user_id' => $user->id,
        ]);

        config()->set('app.key', $newKey);
        config()->set('app.previous_keys', [$oldKey]);

        $originalEncryptedPayload = $app->getRawOriginal('payload');
        $originalEncryptedFile = Storage::disk('private')->get($filePath);

        $this->artisan('maintenance:encryption:reencrypt', ['--dry-run' => true])
            ->assertExitCode(0);

        $this->assertSame($originalEncryptedPayload, AppModel::findOrFail($app->id)->getRawOriginal('payload'));
        $this->assertSame($originalEncryptedFile, Storage::disk('private')->get($filePath));

        $this->artisan('maintenance:encryption:reencrypt')
            ->assertExitCode(0);

        $updatedPayload = AppModel::findOrFail($app->id)->getRawOriginal('payload');
        $updatedFile = Storage::disk('private')->get($filePath);

        $this->assertNotSame($originalEncryptedPayload, $updatedPayload);
        $this->assertNotSame($originalEncryptedFile, $updatedFile);
        $this->assertSame($plainPayload, $newEncrypter->decryptString($updatedPayload));
        $this->assertSame($plainFile, $newEncrypter->decrypt($updatedFile));

        // Verify data decrypts with ONLY the new key (no previous_keys)
        config()->set('app.previous_keys', []);
        $this->app->forgetInstance('encrypter');

        $reloadedApp = AppModel::findOrFail($app->id);
        $this->assertSame('alice', $reloadedApp->payload('user'));
        $this->assertSame('s3cr3t-pass', $reloadedApp->payload('password'));
        $this->assertSame($plainFile, FileModel::findOrFail($file->id)->fileContentsGet());
    }

    /**
     * @return void
     */
    public function testRefusesPublicTargetKey(): void
    {
        config()->set('app.key', Command::PUBLIC_DEFAULT_APP_KEY);
        config()->set('app.previous_keys', ['base64:'.base64_encode(random_bytes(32))]);

        $this->artisan('maintenance:encryption:reencrypt')
            ->assertExitCode(1);
    }

    /**
     * @return void
     */
    public function testRefusesMissingPreviousKeys(): void
    {
        config()->set('app.key', 'base64:'.base64_encode(random_bytes(32)));
        config()->set('app.previous_keys', []);

        $this->artisan('maintenance:encryption:reencrypt')
            ->assertExitCode(1);
    }

    /**
     * @return void
     */
    public function testFailsWithoutMutatingWhenRecordCannotBeDecrypted(): void
    {
        Storage::fake('private');

        $unrelatedKey = 'base64:'.base64_encode(random_bytes(32));
        $oldKey = 'base64:'.base64_encode(random_bytes(32));
        $newKey = 'base64:'.base64_encode(random_bytes(32));

        $unrelatedEncrypter = new Encrypter($this->decodeKey($unrelatedKey), 'AES-256-CBC');
        $oldEncrypter = new Encrypter($this->decodeKey($oldKey), 'AES-256-CBC');

        $user = $this->factoryCreate(UserModel::class);

        $goodApp = AppModel::create([
            'type' => 'website',
            'name' => 'Good App',
            'payload' => $oldEncrypter->encryptString(json_encode(['user' => 'ok'])),
            'shared' => false,
            'editable' => false,
            'archived' => false,
            'user_id' => $user->id,
        ]);

        AppModel::create([
            'type' => 'website',
            'name' => 'Broken App',
            'payload' => $unrelatedEncrypter->encryptString(json_encode(['user' => 'bad'])),
            'shared' => false,
            'editable' => false,
            'archived' => false,
            'user_id' => $user->id,
        ]);

        $goodRaw = $goodApp->getRawOriginal('payload');

        config()->set('app.key', $newKey);
        config()->set('app.previous_keys', [$oldKey]);

        $this->artisan('maintenance:encryption:reencrypt')
            ->assertExitCode(1);

        $this->assertSame($goodRaw, AppModel::findOrFail($goodApp->id)->getRawOriginal('payload'));
    }

    /**
     * @param string $key
     *
     * @return string
     */
    protected function decodeKey(string $key): string
    {
        return base64_decode(Str::after($key, 'base64:'), true);
    }
}
