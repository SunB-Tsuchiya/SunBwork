<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** 在籍ボード外部公開: 認証コード通知（プレーンテキスト） */
class ExternalBoardCodeMail extends Mailable
{
    // 送信元は在籍ボード専用のアドレスにする（迷惑メール判定の回避と、他のシステムメールとの区別のため）。
    // サイト全体の MAIL_FROM_ADDRESS は変えず、このメールだけに適用する。
    public const FROM_ADDRESS = 'zaiseki@sun-brain.co.jp';
    public const FROM_NAME = 'サン・ブレーン 在籍ボード';

    public function __construct(
        public readonly string $code,
        public readonly int $validMinutes,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            from: new Address(self::FROM_ADDRESS, self::FROM_NAME),
            subject: '【サン・ブレーン】在籍ボード 認証コード',
        );
    }

    public function content(): Content
    {
        return new Content(text: 'emails.external_board_code');
    }
}
