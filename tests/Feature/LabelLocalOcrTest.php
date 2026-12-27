<?php

namespace Tests\Feature;

use App\Services\LabelItemPdfParser;
use App\Services\LocalTesseractService;
use App\Services\OcrSpaceService;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class LabelLocalOcrTest extends TestCase
{
    public function test_サーバー内の方式ではラベルの画像を外部に送らない(): void
    {
        // 読み取りソフトの代わりに、受け取った指定をそのまま出すスクリプトを使う
        $binary = tempnam(sys_get_temp_dir(), 'ocr');
        file_put_contents($binary, "#!/bin/sh\necho \"$@\"\n");
        chmod($binary, 0755);
        config(['services.tesseract.driver' => 'local', 'services.tesseract.binary' => $binary,
            'services.ocr_space.api_key' => 'dummy']);
        Http::fake();

        $service = app(OcrSpaceService::class);
        $this->assertInstanceOf(LocalTesseractService::class, $service);
        $args = $service->recognizeFullPage($binary);

        $this->assertStringContainsString('-l jpn --psm 6 -c preserve_interword_spaces=1', $args);
        Http::assertNothingSent();
        unlink($binary);
    }

    public function test_読み取った文章からテストと品目を取り出せる(): void
    {
        $parsed = app(LabelItemPdfParser::class)->parse("3/21 実施架空テスト 新4年\n一式表記部署あり\n\n① 国算社理 問題\n\n③ 国語 DI答案用紙\n");

        $this->assertSame('架空テスト', $parsed['tests'][0]['name_raw']);
        $this->assertTrue($parsed['ichishiki']);
        $this->assertSame([50, 250], array_column($parsed['items'], 'max_box'));
    }
}
