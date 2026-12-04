<?php

declare(strict_types=1);

namespace AnzuSystems\CoreDamBundle\Tests\Controller\Api\Sys\V1;

use AnzuSystems\CoreDamBundle\DataFixtures\AbstractAssetFileFixtures;
use AnzuSystems\CoreDamBundle\Domain\Image\ImageUrlFactory;
use AnzuSystems\CoreDamBundle\Entity\Asset;
use AnzuSystems\CoreDamBundle\Entity\Author;
use AnzuSystems\CoreDamBundle\Entity\ImageFile;
use AnzuSystems\CoreDamBundle\Entity\Keyword;
use AnzuSystems\CoreDamBundle\Entity\RegionOfInterest;
use AnzuSystems\CoreDamBundle\Model\Enum\AssetStatus;
use AnzuSystems\CoreDamBundle\Repository\AssetFileRouteRepository;
use AnzuSystems\CoreDamBundle\Tests\Controller\Api\AbstractAssetFileApiController;
use AnzuSystems\CoreDamBundle\Tests\Data\Entity\User;
use AnzuSystems\CoreDamBundle\Tests\Data\Fixtures\AssetLicenceFixtures as TestAssetLicenceFixtures;
use AnzuSystems\CoreDamBundle\Tests\Data\Model\AssetFileSysUrl;
use Symfony\Component\HttpFoundation\Response;

final class AssetFileControllerTest extends AbstractAssetFileApiController
{
    private const string TEST_DATA_FILENAME = 'metadata_image.jpeg';

    protected ImageUrlFactory $imageUrlFactory;

    protected function setUp(): void
    {
        parent::setUp();
        /** @var ImageUrlFactory $imageUrlFactory */
        $imageUrlFactory = static::getContainer()->get(ImageUrlFactory::class);
        $this->imageUrlFactory = $imageUrlFactory;
    }

    public function testCreate(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);

        $fixturesImagePath = AbstractAssetFileFixtures::DATA_PATH . self::TEST_DATA_FILENAME;
        $fileSystem = $this->filesystemProvider->getFileSystemByStorageName('cms.image');
        $fileSystem->write(self::TEST_DATA_FILENAME, file_get_contents($fixturesImagePath));

        $response = $client->post(AssetFileSysUrl::create(), [
            'licence' => 100_000,
            'path' => self::TEST_DATA_FILENAME,
            'customData' => [
                'title' => 'Titulok',
                'headline' => 'Headline',
            ],
            'generatePublicRoute' => true,
        ]);

        $fileSystem->delete(self::TEST_DATA_FILENAME);

        $this->assertEquals($response->getStatusCode(), Response::HTTP_OK, $response->getContent());
        $responseData = json_decode($response->getContent(), true);
        $this->assertEqualsCanonicalizing(
            [
                'title' => 'Titulok',
                'headline' => 'Headline',
                'description' => 'Happy elderly man with walking stick and smiling senior people relaxing in the garden',
                'creditLine' => 'Photographee.eu - stock.adobe.co',
                'copyrightNotice' => 'Shaquille Ferguson Photographee.eu',
                'rightsUsageTerms' => 'Shaquille Ferguson Photographee.eu',
            ],
            $responseData['customData']
        );

        $response = $client->get(sprintf('http://image.anzusystems.localhost/image/original/%s.jpg', $responseData['id']));

        $this->assertEquals(
            $response ->getStatusCode(),
            Response::HTTP_OK
        );
    }

    public function testCreateOnManualUploadDisabledLicence(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);

        $fixturesImagePath = AbstractAssetFileFixtures::DATA_PATH . self::TEST_DATA_FILENAME;
        $fileSystem = $this->filesystemProvider->getFileSystemByStorageName('cms.image');
        $fileSystem->write(self::TEST_DATA_FILENAME, file_get_contents($fixturesImagePath));

        $response = $client->post(AssetFileSysUrl::create(), [
            'licence' => TestAssetLicenceFixtures::LICENCE_NO_UPLOAD_ID,
            'path' => self::TEST_DATA_FILENAME,
            'customData' => [
                'title' => 'Titulok',
                'headline' => 'Headline',
            ],
            'generatePublicRoute' => true,
        ]);

        $fileSystem->delete(self::TEST_DATA_FILENAME);

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), $response->getContent());
    }

    public function testCreateFromUrl(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $response = $client->post(AssetFileSysUrl::createFromUrl(), [
            'licence' => 100_000,
            'url' => 'http://core-dam.sme.localhost/download-file?file=50x50',
            'customData' => [
                'title' => 'Titulok',
                'headline' => 'Headline',
            ],
            'generatePublicRoute' => false,
            'authors' => [
                'Aarne Ormonde',
                'New author',
            ],
            'keywords' => [
                'News',
                'New keyword',
            ],
        ]);

        $this->assertEquals(Response::HTTP_OK, $response ->getStatusCode());

        $responseData = json_decode($response->getContent(), true);

        $asset = $this->entityManager->getRepository(Asset::class)->find($responseData['assetId']);
        $this->assertEquals(AssetStatus::WithFile, $asset->getAttributes()->getStatus());

        $this->assertEqualsCanonicalizing(
            [
                'title' => 'Titulok',
                'headline' => 'Headline',
            ],
            $responseData['customData']
        );

        $this->assertKeywordExists('News');
        $this->assertKeywordExists('New keyword');
        $this->assertAuthorExists('Aarne Ormonde');
        $this->assertAuthorExists('New author');
    }

    public function testCreateFromUrlWithPublicRouteMakesProcessedFilePublic(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $response = $client->post(AssetFileSysUrl::createFromUrl(), [
            'licence' => 100_000,
            'url' => 'http://core-dam.sme.localhost/download-file?file=50x50&route=public',
            'customData' => [
                'title' => 'Titulok',
            ],
            'generatePublicRoute' => true,
        ]);

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), $response->getContent());
        $responseData = json_decode($response->getContent(), true);

        $this->assertNotNull(
            static::getContainer()->get(AssetFileRouteRepository::class)->findMainByAssetFile($responseData['id'])
        );
    }

    public function testCreateFromUrlDedupKeepsRoute(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $url = 'http://core-dam.sme.localhost/download-file?file=50x50&dedup=route';
        $payload = [
            'licence' => 100_000,
            'url' => $url,
            'customData' => [
                'title' => 'Titulok',
                'headline' => 'Headline',
            ],
            'generatePublicRoute' => false,
        ];

        $firstResponse = $client->post(AssetFileSysUrl::createFromUrl(), $payload);
        $this->assertEquals(Response::HTTP_OK, $firstResponse->getStatusCode(), $firstResponse->getContent());
        $firstData = json_decode($firstResponse->getContent(), true);

        $secondResponse = $client->post(AssetFileSysUrl::createFromUrl(), [...$payload, 'generatePublicRoute' => true]);
        $this->assertEquals(Response::HTTP_OK, $secondResponse->getStatusCode(), $secondResponse->getContent());
        $secondData = json_decode($secondResponse->getContent(), true);

        $this->assertSame($firstData['assetId'], $secondData['assetId']);
        $this->assertSame($firstData['id'], $secondData['id']);
        $this->assertNull(
            static::getContainer()->get(AssetFileRouteRepository::class)->findMainByAssetFile($secondData['id'])
        );
    }

    public function testCreateFromUrlWithSourceCropSetsDefaultRoi(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $response = $client->post(AssetFileSysUrl::createFromUrl(), $this->createUrlPayload(
            'crop=new',
            ['x' => 5, 'y' => 10, 'width' => 20, 'height' => 10]
        ));

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), $response->getContent());
        $roi = $this->getDefaultRoi(json_decode($response->getContent(), true)['id']);

        $this->assertSame(5, $roi->getPointX());
        $this->assertSame(10, $roi->getPointY());
        $this->assertEqualsWithDelta(20 / $roi->getImage()->getImageAttributes()->getWidth(), $roi->getPercentageWidth(), 0.000_001);
        $this->assertEqualsWithDelta(10 / $roi->getImage()->getImageAttributes()->getHeight(), $roi->getPercentageHeight(), 0.000_001);
    }

    public function testCreateFromUrlDedupIgnoresSourceCrop(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $firstResponse = $client->post(AssetFileSysUrl::createFromUrl(), $this->createUrlPayload(
            'crop=dedup',
            ['x' => 5, 'y' => 10, 'width' => 20, 'height' => 10]
        ));
        $this->assertEquals(Response::HTTP_OK, $firstResponse->getStatusCode(), $firstResponse->getContent());
        $firstId = json_decode($firstResponse->getContent(), true)['id'];
        $expected = $this->getDefaultRoi($firstId);
        $expectedValues = [
            $expected->getPointX(),
            $expected->getPointY(),
            $expected->getPercentageWidth(),
            $expected->getPercentageHeight(),
        ];

        $secondResponse = $client->post(AssetFileSysUrl::createFromUrl(), $this->createUrlPayload(
            'crop=dedup',
            ['x' => 0, 'y' => 0, 'width' => 30, 'height' => 30]
        ));
        $this->assertEquals(Response::HTTP_OK, $secondResponse->getStatusCode(), $secondResponse->getContent());
        $this->assertSame($firstId, json_decode($secondResponse->getContent(), true)['id']);

        $roi = $this->getDefaultRoi($firstId);
        $this->assertSame(
            $expectedValues,
            [$roi->getPointX(), $roi->getPointY(), $roi->getPercentageWidth(), $roi->getPercentageHeight()]
        );
    }

    public function testCreateFromUrlWithSourceCropOutsideImageKeepsDefaultRoi(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $withoutCrop = $client->post(AssetFileSysUrl::createFromUrl(), $this->createUrlPayload('crop=default'));
        $this->assertEquals(Response::HTTP_OK, $withoutCrop->getStatusCode(), $withoutCrop->getContent());
        $default = $this->getDefaultRoi(json_decode($withoutCrop->getContent(), true)['id']);

        $outside = $client->post(AssetFileSysUrl::createFromUrl(), $this->createUrlPayload(
            'crop=outside',
            ['x' => 40, 'y' => 40, 'width' => 100, 'height' => 100]
        ));
        $this->assertEquals(Response::HTTP_OK, $outside->getStatusCode(), $outside->getContent());
        $roi = $this->getDefaultRoi(json_decode($outside->getContent(), true)['id']);

        $this->assertSame(
            [$default->getPointX(), $default->getPointY(), $default->getPercentageWidth(), $default->getPercentageHeight()],
            [$roi->getPointX(), $roi->getPointY(), $roi->getPercentageWidth(), $roi->getPercentageHeight()]
        );
    }

    public function testCreateFromUrlWithNonPositiveSourceCropKeepsDefaultRoi(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $response = $client->post(AssetFileSysUrl::createFromUrl(), $this->createUrlPayload(
            'crop=empty',
            ['x' => 0, 'y' => 0, 'width' => 0, 'height' => 10]
        ));

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), $response->getContent());
        $roi = $this->getDefaultRoi(json_decode($response->getContent(), true)['id']);
        $this->assertGreaterThan(0.0, $roi->getPercentageWidth());
        $this->assertGreaterThan(0.0, $roi->getPercentageHeight());
    }

    public function testCreateFromUrlWithNullSourceCropKeepsDefaultRoi(): void
    {
        $client = $this->getApiClient(User::ID_CMS_USER);
        $response = $client->post(AssetFileSysUrl::createFromUrl(), [
            ...$this->createUrlPayload('crop=null'),
            'sourceCrop' => null,
        ]);

        $this->assertEquals(Response::HTTP_OK, $response->getStatusCode(), $response->getContent());
        $roi = $this->getDefaultRoi(json_decode($response->getContent(), true)['id']);
        $this->assertGreaterThan(0.0, $roi->getPercentageWidth());
    }

    private function createUrlPayload(string $urlSuffix, ?array $sourceCrop = null): array
    {
        $payload = [
            'licence' => 100_000,
            'url' => 'http://core-dam.sme.localhost/download-file?file=50x50&' . $urlSuffix,
            'customData' => [
                'title' => 'Titulok',
            ],
            'generatePublicRoute' => false,
        ];
        if (null !== $sourceCrop) {
            $payload['sourceCrop'] = $sourceCrop;
        }

        return $payload;
    }

    private function getDefaultRoi(string $imageId): RegionOfInterest
    {
        $this->entityManager->clear();
        /** @var ImageFile $image */
        $image = $this->entityManager->getRepository(ImageFile::class)->find($imageId);
        $roi = $image->getRegionsOfInterest()
            ->filter(static fn (RegionOfInterest $roi): bool => RegionOfInterest::FIRST_ROI_POSITION === $roi->getPosition())
            ->first();
        $this->assertInstanceOf(RegionOfInterest::class, $roi);

        return $roi;
    }

    private function assertKeywordExists(string $keyword): void
    {
        $keyword = $this->entityManager->getRepository(Keyword::class)->findOneBy([
            'extSystem' => 1,
            'name' => $keyword,
        ]);

        $this->assertNotNull($keyword);
    }

    private function assertAuthorExists(string $keyword): void
    {
        $author = $this->entityManager->getRepository(Author::class)->findOneBy([
            'extSystem' => 1,
            'name' => $keyword,
        ]);

        $this->assertNotNull($author);
    }
}
