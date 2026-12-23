<?php

namespace App\Addons;

/**
 * Contract for optional features (Pengaya / Add-ons) that an administrator
 * can install or uninstall from the browser.
 */
interface Addon
{
    /**
     * Unique lowercase identifier (slug), e.g. "h5p".
     */
    public function id(): string;

    /**
     * Display name shown in the Add-ons catalog.
     */
    public function name(): string;

    /**
     * Short summary of what this add-on provides.
     */
    public function description(): string;

    /**
     * Semantic version of the bundled add-on.
     */
    public function version(): string;

    /**
     * Category label shown as a badge in the catalog.
     */
    public function category(): string;

    /**
     * Author or maintainer label.
     */
    public function author(): string;

    /**
     * Highlighted capabilities shown on the add-on card.
     *
     * @return list<string>
     */
    public function features(): array;

    /**
     * Lifecycle hook executed when the add-on is installed.
     */
    public function onInstall(): void;

    /**
     * Lifecycle hook executed when the add-on is uninstalled.
     * Existing user data should remain intact so reinstalling restores access.
     */
    public function onUninstall(): void;
}
