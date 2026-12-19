<?php

namespace OpenFoodFactsTests\Unit\OpenFoodFacts;

use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Psr7\Response;
use OpenFoodFacts\Api;
use OpenFoodFacts\Document\FoodDocument;
use PHPUnit\Framework\TestCase;
use Psr\Http\Message\RequestInterface;

class ApiFacetTest extends TestCase
{
    public function testNutritionGradeFacetUsesThePublishedRoute(): void
    {
        $handler = HandlerStack::create(new MockHandler([
            static fn (RequestInterface $request): Response => $request->getUri()->getPath() === '/facets/nutrition-grades.json'
                ? new Response(200, [], '{"tags":[{"id":"a","name":"A","products":12}],"count":1}')
                : new Response(404),
        ]));
        $api = new Api('Unit test', clientInterface: new Client(['handler' => $handler]));

        $grades = $api->getNutrition_grade();

        $this->assertSame(1, $grades->searchCount());
        $grade = $grades->current();
        $this->assertInstanceOf(FoodDocument::class, $grade);
        $this->assertSame('A', $grade->getData()['name']);
    }
}
