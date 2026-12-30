<?php

namespace App\Services;

use App\Models\Events;
use App\Models\EventUsers;
use App\Models\Qr_Code;
use Illuminate\Support\Facades\Log;
use Intervention\Image\ImageManagerStatic as Image;
use SimpleSoftwareIO\QrCode\Facades\QrCode;

class QrCodeGeneratorService
{
    /**
     * توليد كود فريد (5 أرقام) لجدول qr_code
     */
    public function uniqueUuId(): int
    {
        $uuId = random_int(10000, 99999);

        while (Qr_Code::where('uu_id', $uuId)->exists()) {
            $uuId = random_int(10000, 99999);
        }

        return $uuId;
    }

    /**
     * توليد صورة الباركود وحفظها على القرص وتسجيلها/تحديثها في جدول qr_code
     */
    public function generateForEventUser(EventUsers $userEvent, ?Events $event = null): ?Qr_Code
    {
        $event = $event ?: Events::find($userEvent->event_id);

        if (!$event) {
            Log::warning("QrCodeGeneratorService: Event not found for EventUser ID {$userEvent->id}");
            return null;
        }

        $qrDir = public_path('qr_code');
        if (!is_dir($qrDir)) {
            @mkdir($qrDir, 0755, true);
        }

        $uuId = $this->uniqueUuId();
        $imageName = $uuId . '-test-qr.png';

        $this->renderQrImage($event, $uuId, $userEvent, $imageName);

        return Qr_Code::updateOrCreate(
            ['event_user_id' => $userEvent->id],
            [
                'event_id' => $userEvent->event_id,
                'qr' => $imageName,
                'uu_id' => $uuId,
                'counter' => 0,
            ]
        );
    }

    /**
     * رسم صورة الـ QR ودمج بيانات الضيف والمناسبة عليها
     */
    public function renderQrImage(Events $event, int|string $uuId, EventUsers $userEvent, string $imageName): string
    {
        $color = $this->hexToRgb((string) ($event->color ?: '#000000'));

        $nameQr      = $event->name_qr;
        $numberQr    = $event->number_qr;
        $qrHeight    = $event->qr_height;
        $qrWidth     = $event->qr_width;
        $qrX         = $event->qr_x;
        $qrY         = $event->qr_y;
        $imageHeight = $event->image_height;
        $imageWidth  = $event->image_width;
        $textColor   = $event->text_color ?: '#000';

        $rawBgImage = $event->getRawOriginal('image');

        if ($rawBgImage != null && file_exists(public_path('images/' . $rawBgImage))) {
            $link       = asset('scan-qr/' . $uuId);
            $qrTmpPath  = public_path('qr_code/tmp_' . $uuId . '_' . uniqid() . '.png');
            $finalPath  = public_path('qr_code/' . $imageName);

            $qrSize = ($qrWidth > 0 && $qrHeight > 0) ? $qrWidth : 300;

            QrCode::format('png')
                ->size($qrSize)
                ->color($color[0], $color[1], $color[2])
                ->backgroundColor(0, 0, 0, 0)
                ->generate($link, $qrTmpPath);

            $background = Image::make(public_path('images/' . $rawBgImage));

            if ($imageWidth > 0 && $imageHeight > 0) {
                $background->resize($imageWidth, $imageHeight);
            }

            $qr = Image::make($qrTmpPath);

            if ($qrWidth > 0 && $qrHeight > 0) {
                $qr->resize($qrWidth, $qrHeight);
            }

            if ($qrX > 0 || $qrY > 0) {
                $x = $qrX;
                $y = $qrY;
            } else {
                $x = intval(($background->width() - $qr->width()) / 2);
                $y = intval(($background->height() - $qr->height()) / 2);
            }

            $background->insert($qr, 'top-left', $x, $y);

            $fontPath = public_path('font/Tajawal-Regular.ttf');
            if (!file_exists($fontPath)) {
                $fontPath = base_path('resources/fonts/Tajawal-Regular.ttf');
            }
            if (!file_exists($fontPath)) {
                $fontPath = base_path('resources/fonts/DroidArabicKufiRegular.ttf');
            }

            $guestCount = $userEvent->accept_count ?: $userEvent->users_count;

            $arabic  = new \ArPHP\I18N\Arabic('Glyphs');
            $name    = $arabic->utf8Glyphs((string) $userEvent->name);
            $arabic2 = new \ArPHP\I18N\Arabic('Glyphs');
            $name2   = $arabic2->utf8Glyphs('عدد الضيوف ' . $guestCount);

            $suitNum = $userEvent->suit_num ?? null;
            if (!empty($suitNum) && $suitNum != '0' && $suitNum != 0) {
                $arabic3 = new \ArPHP\I18N\Arabic('Glyphs');
                $name3   = $arabic3->utf8Glyphs('رقم الكرسى ' . $suitNum);
            }

            $spaceBelow  = $background->height() - ($y + $qr->height());
            $fontSize    = 20;
            $lineStep    = 25;
            $marginTop   = 15;
            $activeLines = ($nameQr ? 1 : 0) + (($numberQr && $guestCount > 1) ? 1 : 0) + (isset($name3) ? 1 : 0);

            if ($activeLines > 0 && $spaceBelow < ($activeLines * $lineStep + $marginTop)) {
                $marginTop = max(2, intval($marginTop * 0.3));
                $availableForLines = $spaceBelow - $marginTop - 2;
                if ($availableForLines > 0) {
                    $lineStep = max(11, intval($availableForLines / $activeLines));
                    $fontSize = max(10, intval($lineStep * 0.75));
                }
            }

            $centerX = intval($background->width() / 2);
            $textY   = $y + $qr->height() + $marginTop;

            if ($nameQr) {
                $background->text($name, $centerX, $textY, function ($font) use ($fontPath, $fontSize, $textColor) {
                    $font->file($fontPath);
                    $font->size($fontSize);
                    $font->color($textColor);
                    $font->align('center');
                    $font->valign('top');
                });
                $textY += $lineStep;
            }

            if ($numberQr && $guestCount > 1) {
                $background->text($name2, $centerX, $textY, function ($font) use ($fontPath, $fontSize, $textColor) {
                    $font->file($fontPath);
                    $font->size($fontSize);
                    $font->color($textColor);
                    $font->align('center');
                    $font->valign('top');
                });
                $textY += $lineStep;
            }

            if (isset($name3)) {
                $background->text($name3, $centerX, $textY, function ($font) use ($fontPath, $fontSize, $textColor) {
                    $font->file($fontPath);
                    $font->size($fontSize);
                    $font->color($textColor);
                    $font->align('center');
                    $font->valign('top');
                });
            }

            $background->save($finalPath, 100);

            if (file_exists($qrTmpPath)) {
                @unlink($qrTmpPath);
            }

            return $finalPath;
        }

        // التصميم الافتراضي في حالة عدم وجود صورة خلفية مخصصة للمناسبة
        $bg        = public_path('qr-image-v10.jpg');
        $link      = asset('scan-qr/' . $uuId);
        $qrTmpPath = public_path('qr_code/tmp_qr_' . $uuId . '_' . uniqid() . '.png');
        $finalPath = public_path('qr_code/' . $imageName);

        $arabicFont = public_path('font/DroidArabicKufiRegular.ttf');
        if (!file_exists($arabicFont)) {
            $arabicFont = base_path('resources/fonts/DroidArabicKufiRegular.ttf');
        }

        $numberFont = public_path('font/timr45w.ttf');
        if (!file_exists($numberFont)) {
            $numberFont = $arabicFont;
        }

        $datetimeFont = public_path('font/Tajawal-Regular.ttf');
        if (!file_exists($datetimeFont)) {
            $datetimeFont = base_path('resources/fonts/Tajawal-Regular.ttf');
        }
        if (!file_exists($datetimeFont)) {
            $datetimeFont = $arabicFont;
        }

        $qrSize       = 450;
        $yTitle       = 580;
        $yTickets     = 900;
        $xLeftTicket  = 600;
        $xRightTicket = 1430;
        $yMobile      = 1120;
        $yDatetime    = 1200;
        $yQr          = 1270;

        QrCode::format('png')
            ->size($qrSize)
            ->color($color[0], $color[1], $color[2])
            ->backgroundColor(255, 255, 255, 0)
            ->margin(1)
            ->generate($link, $qrTmpPath);

        $img = Image::make($bg);
        $centerX = intval($img->width() / 2);

        if (!empty(trim((string) ($event->name ?? '')))) {
            $arabic = new \ArPHP\I18N\Arabic('Glyphs');
            $titleText = $arabic->utf8Glyphs(trim((string) $event->name));

            $img->text($titleText, $centerX, $yTitle, function ($font) use ($arabicFont) {
                $font->file($arabicFont);
                $font->size(50);
                $font->color('#fff');
                $font->align('center');
                $font->valign('middle');
            });
        }

        if (isset($userEvent->suit_num) && $userEvent->suit_num != 0) {
            $img->text((string) $userEvent->suit_num, $xLeftTicket, $yTickets, function ($font) use ($numberFont) {
                $font->file($numberFont);
                $font->size(90);
                $font->color('#000000');
                $font->align('center');
                $font->valign('middle');
            });
        }

        if (isset($userEvent->accept_count)) {
            $img->text((string) $userEvent->accept_count, $xRightTicket, $yTickets, function ($font) use ($numberFont) {
                $font->file($numberFont);
                $font->size(90);
                $font->color('#000000');
                $font->align('center');
                $font->valign('middle');
            });
        }

        if (isset($userEvent->mobile)) {
            $img->text((string) $userEvent->mobile, $centerX, $yMobile, function ($font) use ($numberFont) {
                $font->file($numberFont);
                $font->size(90);
                $font->color('#000');
                $font->align('center');
                $font->valign('middle');
            });
        }

        if (isset($event->date) && isset($event->time)) {
            $timeFormatted = $event->time;
            if (!empty($event->time) && ($timestamp = strtotime($event->time)) !== false) {
                $period = date('a', $timestamp);
                $arabic = new \ArPHP\I18N\Arabic('Glyphs');
                $timeFormatted = date('h:i', $timestamp) . ' ' . $arabic->utf8Glyphs($period);
            }
            $datetime = $event->date . ' ' . $timeFormatted;
            $img->text($datetime, $centerX, $yDatetime, function ($font) use ($datetimeFont) {
                $font->file($datetimeFont);
                $font->size(50);
                $font->color('#000000');
                $font->align('center');
                $font->valign('middle');
            });
        }

        $img->insert($qrTmpPath, 'top', 0, $yQr);
        $img->save($finalPath, 100);

        if (file_exists($qrTmpPath)) {
            @unlink($qrTmpPath);
        }

        return $finalPath;
    }

    private function hexToRgb(string $hex): array
    {
        $hex = ltrim(trim($hex), '#');

        if (strlen($hex) === 3) {
            $r = hexdec(str_repeat(substr($hex, 0, 1), 2));
            $g = hexdec(str_repeat(substr($hex, 1, 1), 2));
            $b = hexdec(str_repeat(substr($hex, 2, 1), 2));
        } elseif (strlen($hex) === 6) {
            $r = hexdec(substr($hex, 0, 2));
            $g = hexdec(substr($hex, 2, 2));
            $b = hexdec(substr($hex, 4, 2));
        } else {
            return [0, 0, 0];
        }

        return [$r, $g, $b];
    }
}
