<?php

namespace App\Enums;

/**
 * Jenis luaran hibah (blueprint bagian 10).
 */
enum OutputType: string
{
    case JournalArticle = 'artikel_jurnal';
    case ConferencePaper = 'prosiding';
    case IntellectualProperty = 'hki';
    case Book = 'buku';
    case Prototype = 'prototipe';
    case Software = 'perangkat_lunak';
    case Product = 'produk';
    case MassMedia = 'media_massa';
    case Video = 'video';
    case Other = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::JournalArticle => 'Artikel Jurnal',
            self::ConferencePaper => 'Prosiding Seminar',
            self::IntellectualProperty => 'HKI (Hak Cipta/Paten)',
            self::Book => 'Buku',
            self::Prototype => 'Prototipe',
            self::Software => 'Perangkat Lunak',
            self::Product => 'Produk/Teknologi Tepat Guna',
            self::MassMedia => 'Publikasi Media Massa',
            self::Video => 'Video Kegiatan',
            self::Other => 'Lainnya',
        };
    }
}
