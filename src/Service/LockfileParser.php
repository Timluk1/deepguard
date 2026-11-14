<?php

declare(strict_types=1);

namespace App\Service;

use App\Dto\PackageRef;
use App\Enum\Ecosystem;
use App\Exception\InvalidLockfileException;

/**
 * Extracts the list of installed packages from composer.lock / package-lock.json (v2, v3).
 */
final class LockfileParser
{
    private const NODE_MODULES = 'node_modules/';

    /**
     * @return list<PackageRef>
     *
     * @throws InvalidLockfileException
     */
    public function parse(string $json, Ecosystem $ecosystem): array
    {
        try {
            $data = json_decode($json, true, 512, \JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            throw InvalidLockfileException::invalidJson($e);
        }

        if (!\is_array($data) || array_is_list($data)) {
            throw InvalidLockfileException::invalidStructure($ecosystem, 'ожидается JSON-объект.');
        }

        $packages = match ($ecosystem) {
            Ecosystem::Packagist => $this->parseComposer($data),
            Ecosystem::Npm => $this->parseNpm($data),
        };

        if ([] === $packages) {
            throw InvalidLockfileException::noPackages();
        }

        return $packages;
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<PackageRef>
     */
    private function parseComposer(array $data): array
    {
        if (!isset($data['packages']) || !\is_array($data['packages']) || !array_is_list($data['packages'])) {
            throw InvalidLockfileException::invalidStructure(Ecosystem::Packagist, 'отсутствует список "packages".');
        }

        $devPackages = $data['packages-dev'] ?? [];
        if (!\is_array($devPackages) || !array_is_list($devPackages)) {
            throw InvalidLockfileException::invalidStructure(Ecosystem::Packagist, 'поле "packages-dev" должно быть списком.');
        }

        /** @var array<string, PackageRef> $result */
        $result = [];
        foreach ([[$data['packages'], false], [$devPackages, true]] as [$list, $isDev]) {
            foreach ($list as $entry) {
                if (!\is_array($entry)
                    || !isset($entry['name'], $entry['version'])
                    || !\is_string($entry['name'])
                    || !\is_string($entry['version'])
                    || '' === $entry['name']
                    || '' === $entry['version']
                ) {
                    throw InvalidLockfileException::invalidStructure(Ecosystem::Packagist, 'у пакета отсутствуют поля "name" или "version".');
                }

                $version = $entry['version'];
                // Branch aliases (dev-master, dev-main…) are unknown to OSV.
                if (str_starts_with($version, 'dev-')) {
                    continue;
                }
                if (1 === preg_match('/^v\d/', $version)) {
                    $version = substr($version, 1);
                }

                $this->add($result, new PackageRef($entry['name'], $version, $isDev));
            }
        }

        return array_values($result);
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<PackageRef>
     */
    private function parseNpm(array $data): array
    {
        $lockfileVersion = $data['lockfileVersion'] ?? null;
        if (!\is_int($lockfileVersion)) {
            throw InvalidLockfileException::invalidStructure(Ecosystem::Npm, 'отсутствует поле "lockfileVersion".');
        }
        if ($lockfileVersion < 2) {
            throw InvalidLockfileException::unsupportedNpmVersion($lockfileVersion);
        }

        $packages = $data['packages'] ?? null;
        if (!\is_array($packages) || ([] !== $packages && array_is_list($packages))) {
            throw InvalidLockfileException::invalidStructure(Ecosystem::Npm, 'отсутствует объект "packages".');
        }

        /** @var array<string, PackageRef> $result */
        $result = [];
        foreach ($packages as $path => $entry) {
            $path = (string) $path;
            if ('' === $path) {
                continue; // the root project itself
            }
            if (!\is_array($entry)) {
                throw InvalidLockfileException::invalidStructure(Ecosystem::Npm, sprintf('некорректная запись "%s".', $path));
            }
            if (true === ($entry['link'] ?? false)) {
                continue; // symlink to a workspace package
            }

            $pos = strrpos($path, self::NODE_MODULES);
            if (false === $pos) {
                continue; // local workspace folder, not a registry package
            }

            $name = isset($entry['name']) && \is_string($entry['name']) && '' !== $entry['name']
                ? $entry['name']
                : substr($path, $pos + \strlen(self::NODE_MODULES));
            $version = $entry['version'] ?? null;
            if ('' === $name || !\is_string($version) || '' === $version) {
                continue;
            }

            $this->add($result, new PackageRef($name, $version, true === ($entry['dev'] ?? false)));
        }

        return array_values($result);
    }

    /**
     * Deduplicates by name@version; a production occurrence wins over a dev one.
     *
     * @param array<string, PackageRef> $result
     */
    private function add(array &$result, PackageRef $package): void
    {
        $key = $package->key();
        if (!isset($result[$key]) || ($result[$key]->isDev && !$package->isDev)) {
            $result[$key] = $package;
        }
    }
}
