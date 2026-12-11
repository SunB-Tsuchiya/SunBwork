<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** 在籍ボード外部公開: 認証コード通知（プレーンテキスト） */
class ExternalBoardCodeMail extends Mailable
{
    /** 専用の送信設定（config/mail.php の mailers.external_board）の名前 */
    public const DEDICATED_MAILER = 'external_board';

    public function __construct(
        public readonly string $code,
        public readonly int $validMinutes,
    ) {}

    /**
     * 専用アカウント（zaiseki のメールボックス）でログインして送る設定が揃っているか。
     * ログインしたアカウントと送信元が違うと、さくらでは黙って捨てられたため、
     * 専用アカウントが使えるときだけ、送信元を在籍ボード専用アドレスにする。
     * 未設定のときは、サイト共通の送信設定（MAIL_*）と送信元でそのまま送る。
     */
    public static function usesDedicatedMailer(): bool
    {
        return filled(config('mail.mailers.' . self::DEDICATED_MAILER . '.username'))
            && filled(config('mail.mailers.' . self::DEDICATED_MAILER . '.password'));
    }

    public function envelope(): Envelope
    {
        $subject = '【サン・ブレーン】在籍ボード 認証コード';

        if (! self::usesDedicatedMailer()) {
            return new Envelope(subject: $subject);
        }

        return new Envelope(
            from: new Address(
                (string) config('mail.external_board.from_address'),
                (string) config('mail.external_board.from_name'),
            ),
            subject: $subject,
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.external_board_code');
    }
}
