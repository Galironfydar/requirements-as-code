<?php

namespace RequirementsAsCode\Behat;

use Behat\Behat\Context\Context;
use Behat\Hook\AfterScenario;
use Behat\Hook\AfterSuite;
use Behat\Hook\BeforeScenario;
use Behat\Step\Given;
use Behat\Step\Then;
use Behat\Step\When;
use PHPUnit\Framework\Assert;
use Symfony\Component\HttpKernel\KernelInterface;
use Symfony\Component\Panther\Client;
use Zenstruck\Foundry\Configuration;
use Zenstruck\Foundry\Persistence\ResetDatabase\ResetDatabaseManager;

/**
 * Base for Panther-driven feature contexts: boots Foundry + resets the database per
 * scenario and provides the shared browsing steps. Each Behat suite must use exactly
 * one context extending this class — a second one would duplicate hooks and step
 * definitions (see README).
 */
abstract class PantherFoundryContext implements Context
{
    protected ?Client $client = null;
    protected array $formData = [];

    public function __construct(
        protected readonly KernelInterface $kernel,
        private readonly Configuration $foundryConfiguration,
    ) {
    }

    #[BeforeScenario]
    public function bootFoundryAndPanther(): void
    {
        Configuration::boot($this->foundryConfiguration);
        ResetDatabaseManager::resetBeforeFirstTest($this->kernel);
        ResetDatabaseManager::resetBeforeEachTest($this->kernel);

        $this->client = PantherBridge::client();
        // The browser is reused across scenarios; drop session cookies so each
        // scenario starts anonymous (DB ids are reused after reset, so a stale
        // session cookie can silently re-authenticate as a different user).
        $this->client->getWebDriver()->manage()->deleteAllCookies();
        $this->formData = [];
    }

    #[AfterScenario]
    public function shutdownFoundry(): void
    {
        Configuration::shutdown();
    }

    #[AfterSuite]
    public static function stopPantherServer(): void
    {
        PantherBridge::stopWebServer();
    }

    #[Given('I am on the login page')]
    public function iAmOnTheLoginPage(): void
    {
        $this->client->request('GET', '/login');
    }

    #[When('I fill in :field with :value')]
    public function iFillInWith(string $field, string $value): void
    {
        $map = [
            'Username' => '_username',
            'Password' => '_password',
        ];

        $this->formData[$map[$field] ?? $field] = $value;
    }

    #[When('I press :button')]
    public function iPress(string $button): void
    {
        $this->client->submitForm($button, $this->formData);
        $this->formData = [];
    }

    #[Then('I should see :text')]
    public function iShouldSee(string $text): void
    {
        try {
            $this->client->waitForElementToContain('body', $text);
        } catch (\Throwable $e) {
            $dump = \sprintf('var/behat-fail-%s.html', date('His'));
            @file_put_contents($dump, $this->client->getPageSource());

            throw new \RuntimeException(\sprintf('%s (page source dumped to %s)', $e->getMessage(), $dump), previous: $e);
        }

        Assert::assertStringContainsString($text, $this->client->getCrawler()->filter('body')->text());
    }
}
