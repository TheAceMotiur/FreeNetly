<?php

namespace App\Enums;

enum FtpProtocol: string
{
    case Ftp = 'ftp';
    case Ftps = 'ftps';
    case Sftp = 'sftp';

    public function label(): string
    {
        return match ($this) {
            self::Ftp => 'FTP',
            self::Ftps => 'FTPS',
            self::Sftp => 'SFTP',
        };
    }

    public function tagline(): string
    {
        return match ($this) {
            self::Ftp => 'Plain FTP on port 21, supported by every legacy client',
            self::Ftps => 'FTP over explicit TLS on port 21 with a valid certificate',
            self::Sftp => 'Encrypted file transfer tunnelled over SSH on port 22',
        };
    }

    public function port(): int
    {
        return match ($this) {
            self::Ftp, self::Ftps => 21,
            self::Sftp => 22,
        };
    }

    public function isEncrypted(): bool
    {
        return $this !== self::Ftp;
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    public static function options(): array
    {
        return array_map(static fn (self $protocol): array => [
            'value' => $protocol->value,
            'label' => $protocol->label(),
            'tagline' => $protocol->tagline(),
            'port' => $protocol->port(),
            'isEncrypted' => $protocol->isEncrypted(),
        ], self::cases());
    }
}
