<?php

namespace App\Platform;

use App\Models\BackupLog;
use App\Models\Platform\Merchant;

/**
 * One database the Google Drive backup saves. With the platform on: the platform itself and
 * every store, also closed ones. With it off: only the .env database, as before.
 *
 * The start of the file name says which database is inside. Old files are cleaned up by that
 * name, so a database whose backup fails keeps the copies it has.
 */
class BackupTarget
{
    /** The only name before the platform. Still cleaned up and counted for the store of that time. */
    public const OLD_NAME = 'bilaighor-db';

    /** @param list<string> $fileNames the first one is used for new files */
    public function __construct(public readonly string $name, public readonly ?string $connection, public readonly array $fileNames)
    {
    }

    /** @return list<self> */
    public static function all(): array
    {
        if (! config('platform.enabled')) {
            return [new self('Database', null, [self::OLD_NAME])];
        }

        $stores = Merchant::orderBy('id')->get()->map(fn (Merchant $merchant) => new self(
            $merchant->name,
            app(MerchantContext::class)->connectionFor($merchant),
            // backup_logs.filename holds 100 characters; the id keeps shortened names apart.
            ["store-{$merchant->getKey()}-".substr($merchant->slug, 0, 50).'-db', ...($merchant->storage_key === null ? [self::OLD_NAME] : [])],
        ));

        return [new self('Platform', 'platform', ['platform-db']), ...$stores];
    }

    public function fileName(): string
    {
        return $this->fileNames[0].'-'.now()->format('Y-m-d-H-i-s').'.sql.gz';
    }

    /** The newest upload to Google Drive with this status. The .env store keeps the log for all of them. */
    public function lastLog(string $status): ?BackupLog
    {
        return BackupLog::on('mysql')->where('destination', 'google_drive')->where('status', $status)
            ->where(function ($query) {
                foreach ($this->fileNames as $name) {
                    $query->orWhere('filename', 'like', $name.'-%');
                }
            })->latest('completed_at')->first();
    }
}
