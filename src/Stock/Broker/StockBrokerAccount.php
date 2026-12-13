<?php

declare(strict_types = 1);

namespace App\Stock\Broker;

use App\Admin\AppAdmin;
use App\Currency\CurrencyEnum;
use App\Doctrine\CreatedAt;
use App\Doctrine\Entity;
use App\Doctrine\SimpleUuid;
use App\Doctrine\UpdatedAt;
use Doctrine\DBAL\Types\Types;
use Doctrine\ORM\Mapping as ORM;
use Mistrfilda\Datetime\Types\ImmutableDateTime;
use Ramsey\Uuid\Uuid;

#[ORM\Entity]
#[ORM\Table(name: 'stock_broker_account')]
class StockBrokerAccount implements Entity
{

	use SimpleUuid;
	use CreatedAt;
	use UpdatedAt;

	#[ORM\ManyToOne(targetEntity: AppAdmin::class)]
	#[ORM\JoinColumn(nullable: false)]
	private AppAdmin $appAdmin;

	#[ORM\Column(type: Types::STRING, enumType: StockBrokerProviderEnum::class)]
	private StockBrokerProviderEnum $provider;

	#[ORM\Column(type: Types::STRING, length: 120)]
	private string $name;

	#[ORM\Column(type: Types::STRING, enumType: StockBrokerAccountTypeEnum::class)]
	private StockBrokerAccountTypeEnum $accountType;

	#[ORM\Column(type: Types::STRING, enumType: CurrencyEnum::class, nullable: true)]
	private CurrencyEnum|null $defaultCurrency = null;

	#[ORM\Column(type: Types::TEXT, nullable: true)]
	private string|null $notes = null;

	#[ORM\Column(type: Types::BOOLEAN)]
	private bool $isDefault = false;

	#[ORM\Column(type: Types::BOOLEAN)]
	private bool $isActive = true;

	public function __construct(
		AppAdmin $appAdmin,
		StockBrokerProviderEnum $provider,
		string $name,
		StockBrokerAccountTypeEnum $accountType,
		CurrencyEnum|null $defaultCurrency,
		string|null $notes,
		bool $isDefault,
		bool $isActive,
		ImmutableDateTime $now,
	)
	{
		$this->id = Uuid::uuid4();
		$this->appAdmin = $appAdmin;
		$this->createdAt = $now;
		$this->update($provider, $name, $accountType, $defaultCurrency, $notes, $isDefault, $isActive, $now);
	}

	public function update(
		StockBrokerProviderEnum $provider,
		string $name,
		StockBrokerAccountTypeEnum $accountType,
		CurrencyEnum|null $defaultCurrency,
		string|null $notes,
		bool $isDefault,
		bool $isActive,
		ImmutableDateTime $now,
	): void
	{
		$normalizedName = trim($name);
		$normalizedNotes = $notes !== null ? trim($notes) : null;

		$this->provider = $provider;
		$this->name = $normalizedName !== '' ? $normalizedName : $provider->getLabel();
		$this->accountType = $accountType;
		$this->defaultCurrency = $defaultCurrency;
		$this->notes = $normalizedNotes !== '' ? $normalizedNotes : null;
		$this->isDefault = $isDefault;
		$this->isActive = $isActive;
		$this->updatedAt = $now;
	}

	public function clearDefault(ImmutableDateTime $now): void
	{
		$this->isDefault = false;
		$this->updatedAt = $now;
	}

	public function getAppAdmin(): AppAdmin
	{
		return $this->appAdmin;
	}

	public function getProvider(): StockBrokerProviderEnum
	{
		return $this->provider;
	}

	public function getName(): string
	{
		return $this->name;
	}

	public function getAccountType(): StockBrokerAccountTypeEnum
	{
		return $this->accountType;
	}

	public function getDefaultCurrency(): CurrencyEnum|null
	{
		return $this->defaultCurrency;
	}

	public function getNotes(): string|null
	{
		return $this->notes;
	}

	public function isDefault(): bool
	{
		return $this->isDefault;
	}

	public function isActive(): bool
	{
		return $this->isActive;
	}

	public function getDisplayLabel(): string
	{
		return $this->accountType->formatAccountName($this->name);
	}

	/**
	 * @return array<string, mixed>
	 */
	public function toProfileArray(): array
	{
		return [
			'id' => $this->id->toString(),
			'name' => $this->name,
			'provider' => $this->provider->value,
			'providerLabel' => $this->provider->getLabel(),
			'accountType' => $this->accountType->value,
			'defaultCurrency' => $this->defaultCurrency?->value,
			'isDefault' => $this->isDefault,
			'notes' => $this->notes,
		];
	}

}
