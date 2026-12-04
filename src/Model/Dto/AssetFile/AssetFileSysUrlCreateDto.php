<?php

declare(strict_types=1);

namespace AnzuSystems\CoreDamBundle\Model\Dto\AssetFile;

use AnzuSystems\CommonBundle\Exception\ValidationException;
use AnzuSystems\CoreDamBundle\Validator\Constraints as AppAssert;
use AnzuSystems\SerializerBundle\Attributes\Serialize;
use Symfony\Component\Validator\Constraints as Assert;

#[AppAssert\AssetFileSysCreateUrl]
final class AssetFileSysUrlCreateDto extends AbstractAssetFileSysDto
{
    #[Serialize]
    #[Assert\NotBlank(message: ValidationException::ERROR_FIELD_EMPTY)]
    #[Assert\Length(max: 2_048, maxMessage: ValidationException::ERROR_FIELD_LENGTH_MAX)]
    #[Assert\Url(message: ValidationException::ERROR_FIELD_INVALID)]
    private string $url = '';

    #[Serialize]
    private array $authors = [];

    #[Serialize]
    private array $sources = [];

    #[Serialize]
    private array $keywords = [];

    #[Serialize]
    private ?AssetFileSysSourceCropDto $sourceCrop = null;

    public function hasLicence(): bool
    {
        return isset($this->licence);
    }

    public function getUrl(): string
    {
        return $this->url;
    }

    public function setUrl(string $url): self
    {
        $this->url = $url;

        return $this;
    }

    public function getAuthors(): array
    {
        return $this->authors;
    }

    public function setAuthors(array $authors): self
    {
        $this->authors = $authors;

        return $this;
    }

    public function getSources(): array
    {
        return $this->sources;
    }

    public function setSources(array $sources): self
    {
        $this->sources = $sources;

        return $this;
    }

    public function getKeywords(): array
    {
        return $this->keywords;
    }

    public function setKeywords(array $keywords): self
    {
        $this->keywords = $keywords;

        return $this;
    }

    public function getSourceCrop(): ?AssetFileSysSourceCropDto
    {
        return $this->sourceCrop;
    }

    public function setSourceCrop(?AssetFileSysSourceCropDto $sourceCrop): self
    {
        $this->sourceCrop = $sourceCrop;

        return $this;
    }
}
