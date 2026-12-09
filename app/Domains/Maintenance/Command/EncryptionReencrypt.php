<?php declare(strict_types=1);

namespace App\Domains\Maintenance\Command;

use Throwable;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use App\Domains\App\Model\App as AppModel;
use App\Domains\File\Model\File as FileModel;

class EncryptionReencrypt extends CommandAbstract
{
    /**
     * @const string
     */
    public const PUBLIC_DEFAULT_APP_KEY = 'base64:YDd7vBg1pOO9e44ROzZT9MUkfB4p6aKBswlyuNJrxQo=';

    /**
     * @var string
     */
    protected $signature = 'maintenance:encryption:reencrypt {--dry-run : Verify all encrypted payloads and attachments without writing changes}';

    /**
     * @var string
     */
    protected $description = 'Re-encrypt all application payloads and private attachments using the current APP_KEY';

    /**
     * @return int
     */
    public function handle(): int
    {
        $currentKey = trim((string)config('app.key'));
        $cipher = (string)config('app.cipher', 'AES-256-CBC');
        $previousKeys = array_values(array_filter(array_map(
            static fn ($key) => trim((string)$key),
            (array)config('app.previous_keys', [])
        )));

        if ($currentKey === '') {
            $this->error('APP_KEY is empty. Configure a valid target APP_KEY before running this command.');

            return self::FAILURE;
        }

        if ($currentKey === self::PUBLIC_DEFAULT_APP_KEY) {
            $this->error('Refusing to re-encrypt using the public template APP_KEY. Generate a unique APP_KEY first.');

            return self::FAILURE;
        }

        if (empty($previousKeys)) {
            $this->error('APP_PREVIOUS_KEYS is empty. Set APP_PREVIOUS_KEYS to the previous key(s) before rotating.');

            return self::FAILURE;
        }

        try {
            $targetEncrypter = new Encrypter($this->parseKey($currentKey), $cipher);
            $sourceEncrypter = (new Encrypter($this->parseKey($currentKey), $cipher))->previousKeys(
                array_map(fn (string $key) => $this->parseKey($key), $previousKeys)
            );
        } catch (Throwable $e) {
            $this->error('Invalid encryption key configuration: '.$e->getMessage());

            return self::FAILURE;
        }

        $appsToUpdate = [];
        $filesToUpdate = [];
        $storage = Storage::disk('private');

        foreach (AppModel::query()->orderBy('id')->cursor() as $app) {
            $rawPayload = $app->getRawOriginal('payload');

            if (empty($rawPayload)) {
                continue;
            }

            try {
                $plainPayload = $sourceEncrypter->decryptString((string)$rawPayload);
            } catch (Throwable $e) {
                $this->error(sprintf('Failed to decrypt app #%d payload: %s', $app->id, $e->getMessage()));

                return self::FAILURE;
            }

            if (json_decode($plainPayload) === null && json_last_error() !== JSON_ERROR_NONE) {
                $this->error(sprintf('Decrypted app #%d payload is not valid JSON.', $app->id));

                return self::FAILURE;
            }

            $appsToUpdate[$app->id] = $plainPayload;
        }

        foreach (FileModel::query()->orderBy('id')->cursor() as $file) {
            if ($storage->exists($file->path) === false) {
                $this->error(sprintf('Private attachment #%d is missing on disk (%s).', $file->id, $file->path));

                return self::FAILURE;
            }

            $rawContents = $storage->get($file->path);

            if ($rawContents === null) {
                $this->error(sprintf('Failed to read private attachment #%d (%s).', $file->id, $file->path));

                return self::FAILURE;
            }

            try {
                $plainContents = $sourceEncrypter->decrypt($rawContents);
            } catch (Throwable $e) {
                $this->error(sprintf('Failed to decrypt private attachment #%d (%s): %s', $file->id, $file->path, $e->getMessage()));

                return self::FAILURE;
            }

            $filesToUpdate[$file->id] = [
                'path' => $file->path,
                'original' => $rawContents,
                'plain' => $plainContents,
            ];
        }

        if ($this->option('dry-run')) {
            $this->info(sprintf(
                'Dry run succeeded: verified %d app payload(s) and %d private attachment(s). No changes written.',
                count($appsToUpdate),
                count($filesToUpdate)
            ));

            return self::SUCCESS;
        }

        $writtenFiles = [];

        DB::beginTransaction();

        try {
            foreach ($appsToUpdate as $appId => $plainPayload) {
                $encryptedPayload = $targetEncrypter->encryptString($plainPayload);

                if ($targetEncrypter->decryptString($encryptedPayload) !== $plainPayload) {
                    throw new \RuntimeException(sprintf('Verification failed for app #%d.', $appId));
                }

                DB::table(AppModel::TABLE)
                    ->where('id', $appId)
                    ->update(['payload' => $encryptedPayload]);
            }

            foreach ($filesToUpdate as $fileId => $item) {
                $encryptedContents = $targetEncrypter->encrypt($item['plain']);

                if ($targetEncrypter->decrypt($encryptedContents) !== $item['plain']) {
                    throw new \RuntimeException(sprintf('Verification failed for private attachment #%d.', $fileId));
                }

                $writtenFiles[$fileId] = $item;

                if ($storage->put($item['path'], $encryptedContents) === false) {
                    throw new \RuntimeException(sprintf('Failed to write private attachment #%d (%s).', $fileId, $item['path']));
                }
            }

            DB::commit();
        } catch (Throwable $e) {
            DB::rollBack();

            foreach ($writtenFiles as $item) {
                $storage->put($item['path'], $item['original']);
            }

            $this->error('Re-encryption failed and was rolled back: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->info(sprintf(
            'Re-encrypted %d app payload(s) and %d private attachment(s) with the current APP_KEY. You may now remove APP_PREVIOUS_KEYS and restart the application.',
            count($appsToUpdate),
            count($filesToUpdate)
        ));

        return self::SUCCESS;
    }

    /**
     * @param string $key
     *
     * @return string
     */
    protected function parseKey(string $key): string
    {
        if (Str::startsWith($key, 'base64:')) {
            $decoded = base64_decode(Str::after($key, 'base64:'), true);

            if ($decoded === false) {
                throw new \RuntimeException('Invalid base64 key.');
            }

            return $decoded;
        }

        return $key;
    }
}
