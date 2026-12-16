<?php

namespace Tests\Unit\Messaging;

use App\Services\Messaging\TemplateRenderer;
use Tests\TestCase;

/** The Cloud API request body and the readable preview of a template. */
class TemplateRendererTest extends TestCase
{
    private function snapshot(array $overrides = []): array
    {
        return array_merge([
            'id' => 1,
            'name' => 'bayram_tebrik',
            'language' => 'az',
            'header_type' => 'none',
            'header_text' => null,
            'body' => '{{1}}, {{2}} münasibətilə {{3}}',
            'footer' => 'Afrodit’s Bouquet',
            'buttons' => [],
            'variables' => [],
        ], $overrides);
    }

    public function test_body_parameters_are_sent_in_order(): void
    {
        $payload = (new TemplateRenderer())->payload(
            $this->snapshot(),
            [1 => 'Aysel', 2 => '8 Mart', 3 => 'endirim'],
            '994501234567',
        );

        $this->assertSame('whatsapp', $payload['messaging_product']);
        $this->assertSame('994501234567', $payload['to']);
        $this->assertSame('template', $payload['type']);
        $this->assertSame('bayram_tebrik', $payload['template']['name']);
        $this->assertSame('az', $payload['template']['language']['code']);

        $body = collect($payload['template']['components'])->firstWhere('type', 'body');
        $this->assertSame(
            ['Aysel', '8 Mart', 'endirim'],
            array_column($body['parameters'], 'text'),
        );
    }

    public function test_an_image_header_is_sent_as_a_media_id(): void
    {
        $payload = (new TemplateRenderer())->payload(
            $this->snapshot(['header_type' => 'image']),
            [1 => 'Aysel', 2 => '8 Mart', 3 => 'endirim'],
            '994501234567',
            null,
            'media-123',
        );

        $header = collect($payload['template']['components'])->firstWhere('type', 'header');
        $this->assertSame('media-123', $header['parameters'][0]['image']['id']);
    }

    public function test_the_url_button_gets_the_rest_of_the_address_and_opt_out_its_payload(): void
    {
        $payload = (new TemplateRenderer())->payload(
            $this->snapshot([
                'body' => 'Salam',
                'buttons' => [
                    ['type' => 'url', 'text' => 'Buketlərə bax', 'url' => 'https://afrodit.test/shop/{{1}}'],
                    ['type' => 'opt_out', 'text' => 'Reklamları dayandır'],
                ],
            ]),
            [],
            '994501234567',
            'gul-buketi',
        );

        $components = collect($payload['template']['components']);

        $url = $components->firstWhere('sub_type', 'url');
        $this->assertSame('0', $url['index']);
        $this->assertSame('gul-buketi', $url['parameters'][0]['text']);

        $optOut = $components->firstWhere('sub_type', 'quick_reply');
        $this->assertSame('1', $optOut['index']);
        $this->assertSame(TemplateRenderer::OPT_OUT_PAYLOAD, $optOut['parameters'][0]['payload']);

        // A template without variables sends no body component.
        $this->assertNull($components->firstWhere('type', 'body'));
    }

    public function test_line_breaks_and_double_spaces_are_removed_from_parameters(): void
    {
        $this->assertSame('bir iki üç', TemplateRenderer::clean("bir\niki   üç"));
        $this->assertSame('salam', TemplateRenderer::clean("  salam\t"));
        $this->assertSame(250, mb_strlen(TemplateRenderer::clean(str_repeat('ə', 400))));
    }

    public function test_the_preview_reads_like_the_message_the_customer_gets(): void
    {
        $preview = (new TemplateRenderer())->preview(
            $this->snapshot([
                'header_type' => 'text',
                'header_text' => 'Afrodit’s Bouquet',
                'buttons' => [['type' => 'url', 'text' => 'Bax', 'url' => 'https://afrodit.test/shop/{{1}}']],
            ]),
            [1 => 'Aysel', 2 => '8 Mart', 3 => 'endirim'],
            'gul-buketi',
        );

        $this->assertStringContainsString('Afrodit’s Bouquet', $preview);
        $this->assertStringContainsString('Aysel, 8 Mart münasibətilə endirim', $preview);
        $this->assertStringContainsString('[Bax] https://afrodit.test/shop/gul-buketi', $preview);
    }

    public function test_a_variable_without_a_value_stays_visible_in_the_preview(): void
    {
        $preview = (new TemplateRenderer())->preview($this->snapshot(['body' => 'Salam {{1}}']), []);

        $this->assertStringContainsString('{{1}}', $preview);
    }
}
