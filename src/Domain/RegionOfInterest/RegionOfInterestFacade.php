<?php

declare(strict_types=1);

namespace AnzuSystems\CoreDamBundle\Domain\RegionOfInterest;

use AnzuSystems\CommonBundle\Exception\ValidationException;
use AnzuSystems\CommonBundle\Traits\ValidatorAwareTrait;
use AnzuSystems\CoreDamBundle\App;
use AnzuSystems\CoreDamBundle\Domain\Image\ImageManager;
use AnzuSystems\CoreDamBundle\Entity\ImageFile;
use AnzuSystems\CoreDamBundle\Entity\RegionOfInterest;
use AnzuSystems\CoreDamBundle\Event\ManipulatedImageEvent;
use AnzuSystems\CoreDamBundle\Logger\DamLogger;
use AnzuSystems\CoreDamBundle\Model\Dto\AssetFile\AssetFileSysSourceCropDto;
use AnzuSystems\CoreDamBundle\Model\Dto\RegionOfInterest\RegionOfInterestAdmDetailDto;
use AnzuSystems\CoreDamBundle\Traits\EventDispatcherAwareTrait;

class RegionOfInterestFacade
{
    use ValidatorAwareTrait;
    use EventDispatcherAwareTrait;

    private const int PERCENTAGE_PRECISION = 1_000_000;

    public function __construct(
        private readonly RegionOfInterestManager $regionOfInterestManager,
        private readonly RegionOfInterestFactory $regionOfInterestFactory,
        private readonly ImageManager $imageManager,
        private readonly DamLogger $damLogger,
    ) {
    }

    /**
     * @throws ValidationException
     */
    public function create(ImageFile $imageFile, RegionOfInterestAdmDetailDto $createDto): RegionOfInterest
    {
        $this->ensureSameImageEntity($imageFile, $createDto);
        $this->validator->validate($createDto);
        $roi = $this->regionOfInterestFactory->createRoi($createDto);
        $this->imageManager->addRegionOfInterest($imageFile, $roi, false);
        $imageFile->setManipulatedAt(App::getAppDate());

        return $this->regionOfInterestManager->create($roi);
    }

    /**
     * @throws ValidationException
     */
    public function update(
        RegionOfInterest $regionOfInterest,
        RegionOfInterestAdmDetailDto $roiDto,
    ): RegionOfInterest {
        $this->validator->validate($roiDto);
        $event = $this->createEvent($regionOfInterest);
        $regionOfInterest->getImage()->setManipulatedAt(App::getAppDate());
        $this->regionOfInterestManager->update($regionOfInterest, $roiDto);
        $this->dispatcher->dispatch($event);

        return $regionOfInterest;
    }

    public function updateDefaultFromSourceCrop(ImageFile $imageFile, AssetFileSysSourceCropDto $sourceCrop): void
    {
        $defaultRoi = $imageFile->getRegionsOfInterest()
            ->filter(static fn (RegionOfInterest $roi): bool => RegionOfInterest::FIRST_ROI_POSITION === $roi->getPosition())
            ->first();
        $imageAttributes = $imageFile->getImageAttributes();
        if (false === ($defaultRoi instanceof RegionOfInterest)
            || $imageAttributes->getWidth() <= App::ZERO
            || $imageAttributes->getHeight() <= App::ZERO
        ) {
            return;
        }

        $roiDto = RegionOfInterestAdmDetailDto::getInstance($defaultRoi)
            ->setPointX($sourceCrop->getX())
            ->setPointY($sourceCrop->getY())
            ->setPercentageWidth($this->toPercentage($sourceCrop->getWidth(), $imageAttributes->getWidth()))
            ->setPercentageHeight($this->toPercentage($sourceCrop->getHeight(), $imageAttributes->getHeight()));

        try {
            $this->validator->validate($roiDto);
        } catch (ValidationException) {
            $this->damLogger->warning(DamLogger::NAMESPACE_IMAGE_ROI, 'Source crop rejected, default region of interest kept', [
                'imageId' => (string) $imageFile->getId(),
                'x' => $sourceCrop->getX(),
                'y' => $sourceCrop->getY(),
                'width' => $sourceCrop->getWidth(),
                'height' => $sourceCrop->getHeight(),
                'imageWidth' => $imageAttributes->getWidth(),
                'imageHeight' => $imageAttributes->getHeight(),
            ]);

            return;
        }

        $this->regionOfInterestManager->update($defaultRoi, $roiDto);
    }

    public function delete(RegionOfInterest $regionOfInterest): bool
    {
        $event = $this->createEvent($regionOfInterest);
        $regionOfInterest->getImage()->setManipulatedAt(App::getAppDate());
        $regionOfInterest->getImage()->getRegionsOfInterest()->removeElement($regionOfInterest);

        if ($this->regionOfInterestManager->delete($regionOfInterest)) {
            $this->dispatcher->dispatch($event);

            return true;
        }

        return false;
    }

    private function createEvent(RegionOfInterest $regionOfInterest): ManipulatedImageEvent
    {
        return $this->dispatcher->dispatch(new ManipulatedImageEvent(
            imageId: (string) $regionOfInterest->getImage()->getId(),
            roiPositions: [$regionOfInterest->getPosition()],
            extSystem: $regionOfInterest->getImage()->getExtSystem()->getSlug()
        ));
    }

    private function toPercentage(int $pixels, int $total): float
    {
        return floor($pixels / $total * self::PERCENTAGE_PRECISION) / self::PERCENTAGE_PRECISION;
    }

    /**
     * @throws ValidationException
     */
    private function ensureSameImageEntity(ImageFile $imageFile, RegionOfInterestAdmDetailDto $createDto): void
    {
        if ($imageFile->getId() === $createDto->getImage()->getId()) {
            return;
        }

        throw (new ValidationException())
            ->addFormattedError('image', ValidationException::ERROR_FIELD_INVALID);
    }
}
