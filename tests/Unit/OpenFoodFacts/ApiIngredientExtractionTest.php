<?php

namespace OpenFoodFactsTests\Unit\OpenFoodFacts;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use OpenFoodFacts\Api;
use OpenFoodFacts\Exception\BadRequestException;
use OpenFoodFacts\Exception\InvalidBarcodeException;
use OpenFoodFacts\Exception\InvalidParameterException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

class ApiIngredientExtractionTest extends TestCase
{
    private function createApi(MockHandler $mockHandler): Api
    {
        return new Api('Unit test', clientInterface: new Client(['handler' => HandlerStack::create($mockHandler)]));
    }

    public function testExtractIngredientsSendsFormWithDefaultOcrEngine(): void
    {
        $expected = [
            'status' => 0,
            'ingredients_text_from_image' => 'Eau, sucre',
            'ingredients_text_from_image_orig' => null,
            'ocr_engine' => 'google_cloud_vision',
        ];
        $mockHandler = new MockHandler([new Response(200, [], json_encode($expected, JSON_THROW_ON_ERROR))]);
        $api = $this->createApi($mockHandler);

        $result = $api->extractIngredients('0012345678905', 'fr');

        $this->assertSame($expected, $result);
        $request = $mockHandler->getLastRequest();
        $this->assertInstanceOf(RequestInterface::class, $request);
        $this->assertSame('POST', $request->getMethod());
        $this->assertSame('https://world.openfoodfacts.org/cgi/ingredients.pl', (string) $request->getUri());
        $this->assertSame('application/x-www-form-urlencoded', $request->getHeaderLine('Content-Type'));
        $this->assertFalse($request->hasHeader('Authorization'));
        parse_str((string) $request->getBody(), $form);
        $this->assertSame([
            'code'          => '0012345678905',
            'process_image' => '1',
            'id'            => 'ingredients_fr',
            'ocr_engine'    => 'google_cloud_vision',
        ], $form);
    }

    public function testExtractIngredientsReturnsFunctionalFailure(): void
    {
        $api = $this->createApi(new MockHandler([new Response(200, [], '{"status":1,"error":"Image not found"}')]));

        $this->assertSame(['status' => 1, 'error' => 'Image not found'], $api->extractIngredients('123', 'en'));
    }

    public function testExtractIngredientsUsesStagingAndTesseract(): void
    {
        $expected = [
            'status' => 0,
            'ingredients_text_from_image' => 'Sugar',
            'ingredients_text_from_image_orig' => null,
            'ocr_engine' => 'tesseract',
        ];
        $mockHandler = new MockHandler([new Response(200, [], json_encode($expected, JSON_THROW_ON_ERROR))]);
        $api = $this->createApi($mockHandler);
        $api->activeTestMode();
        $api->authentification('contributor', 'password');

        $this->assertSame($expected, $api->extractIngredients('123', 'en', 'tesseract'));
        $request = $mockHandler->getLastRequest();
        $this->assertInstanceOf(RequestInterface::class, $request);
        $this->assertSame('https://world.openfoodfacts.net/cgi/ingredients.pl', (string) $request->getUri());
        $this->assertSame('Basic ' . base64_encode('off:off'), $request->getHeaderLine('Authorization'));
        parse_str((string) $request->getBody(), $form);
        $this->assertSame([
            'code'          => '123',
            'process_image' => '1',
            'id'            => 'ingredients_en',
            'ocr_engine'    => 'tesseract',
        ], $form);
    }

    public static function invalidExtractionArguments(): array
    {
        return [
            'empty barcode' => ['', 'en', 'tesseract', InvalidBarcodeException::class],
            'non-numeric barcode' => ['12x', 'en', 'tesseract', InvalidBarcodeException::class],
            'short language' => ['123', 'e', 'tesseract', InvalidParameterException::class],
            'uppercase language' => ['123', 'EN', 'tesseract', InvalidParameterException::class],
            'regional language' => ['123', 'en-US', 'tesseract', InvalidParameterException::class],
            'trailing newline in language' => ['123', "en\n", 'tesseract', InvalidParameterException::class],
            'unknown OCR engine' => ['123', 'en', 'unknown', InvalidParameterException::class],
        ];
    }

    /** @param class-string<InvalidParameterException> $exception */
    #[DataProvider('invalidExtractionArguments')]
    public function testExtractIngredientsRejectsInvalidArguments(string $barcode, string $language, string $ocrEngine, string $exception): void
    {
        $api = $this->createApi(new MockHandler());

        $this->expectException($exception);
        $api->extractIngredients($barcode, $language, $ocrEngine);
    }

    public function testExtractIngredientsThrowsOnHttpError(): void
    {
        $api = $this->createApi(new MockHandler([new Response(503, [], '{"status":1,"error":"Unavailable"}')]));

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('503');
        $api->extractIngredients('123', 'en');
    }

    public function testExtractIngredientsThrowsOnMalformedJson(): void
    {
        $api = $this->createApi(new MockHandler([new Response(200, [], '{"status":')]));

        $this->expectException(BadRequestException::class);
        $this->expectExceptionMessage('non-JSON response (HTTP 200)');
        $api->extractIngredients('123', 'en');
    }
}
