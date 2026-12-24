<?php

namespace App\Addons\H5p\Library;

/**
 * The parts of H5P's database layer that Falcon does not need: libraries live
 * on disk and content belongs to an Item, so these do nothing.
 *
 * @internal
 */
trait UnusedFrameworkMethods
{
    public function fetchExternalData($url, $data = null, $blocking = true, $stream = null, $fullData = false, $headers = [], $files = [], $method = 'POST')
    {
        return '';
    }

    public function setLibraryTutorialUrl($machineName, $tutorialUrl) {}

    public function getUploadedH5pFolderPath()
    {
        return '';
    }

    public function getUploadedH5pPath()
    {
        return '';
    }

    public function getLibraryConfig($libraries = null)
    {
        return [];
    }

    public function loadLibraries()
    {
        return [];
    }

    public function getAdminUrl()
    {
        return '';
    }

    public function getLibraryId($machineName, $majorVersion = null, $minorVersion = null)
    {
        return false;
    }

    public function isPatchedLibrary($library)
    {
        return false;
    }

    public function isInDevMode()
    {
        return false;
    }

    public function saveLibraryData(&$libraryData, $new = true) {}

    public function insertContent($content, $contentMainId = null)
    {
        return 0;
    }

    public function updateContent($content, $contentMainId = null)
    {
        return 0;
    }

    public function resetContentUserData($contentId) {}

    public function saveLibraryDependencies($libraryId, $dependencies, $dependency_type) {}

    public function copyLibraryUsage($contentId, $copyFromId, $contentMainId = null) {}

    public function deleteContentData($contentId) {}

    public function deleteLibraryUsage($contentId) {}

    public function saveLibraryUsage($contentId, $librariesInUse) {}

    public function getLibraryUsage($libraryId, $skipContent = false)
    {
        return [];
    }

    public function deleteLibraryDependencies($libraryId) {}

    public function lockDependencyStorage() {}

    public function unlockDependencyStorage() {}

    public function deleteLibrary($library) {}

    public function loadContent($id)
    {
        return [];
    }

    public function loadContentDependencies($id, $type = null)
    {
        return [];
    }

    public function setOption($name, $value) {}

    public function updateContentFields($id, $fields) {}

    public function clearFilteredParameters($library_ids) {}

    public function getNumNotFiltered()
    {
        return 0;
    }

    public function getNumContent($libraryId, $skip = null)
    {
        return 0;
    }

    public function getLibraryStats($type)
    {
        return [];
    }

    public function getNumAuthors()
    {
        return 0;
    }

    public function saveCachedAssets($key, $libraries) {}

    public function deleteCachedAssets($library_id)
    {
        return [];
    }

    public function getLibraryContentCount()
    {
        return [];
    }

    public function afterExportCreated($content, $filename) {}

    public function replaceContentTypeCache($contentTypeCache) {}

    public function libraryHasUpgrade($library)
    {
        return false;
    }

    public function replaceContentHubMetadataCache($metadata, $lang) {}

    public function getContentHubMetadataCache($lang = 'en')
    {
        return null;
    }

    public function getContentHubMetadataChecked($lang = 'en')
    {
        return null;
    }

    public function setContentHubMetadataChecked($time, $lang = 'en')
    {
        return false;
    }

    public function resetHubOrganizationData() {}
}
