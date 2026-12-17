<?php

/**
 * Check an archive directory name before it is stored or used by the worker.
 *
 * @param string $code Archive directory name.
 * @return bool Whether the name is a single safe path component.
 */
function offline_archive_valid_code(string $code): bool
{
    return strlen($code) <= 50
        && preg_match('/\A[A-Za-z0-9][A-Za-z0-9_-]*\z/D', $code) === 1;
}

/**
 * Accept an existing archive name as one safe directory component.
 * Older archive names may contain spaces and periods.
 *
 * @param string $code Stored archive directory name.
 * @return bool Whether it can be resolved below the archive root.
 */
function offline_archive_safe_stored_code(string $code): bool
{
    return $code !== ''
        && $code !== '.'
        && $code !== '..'
        && strlen($code) <= 50
        && !str_contains($code, '/')
        && !str_contains($code, '\\')
        && preg_match('/[\x00-\x1F\x7F]/', $code) !== 1;
}

/**
 * Resolve an archive directory below the configured root, rejecting symlinks.
 *
 * @param string $code Stored archive directory name.
 * @return string|false Safe directory path, or false if the root or directory is unsafe.
 */
function offline_archive_directory(string $code): string|false
{
    if (!offline_archive_safe_stored_code($code)) {
        return false;
    }

    $root = realpath($GLOBALS['offline_archive_archivepath']);
    if ($root === false || !is_dir($root)) {
        return false;
    }

    $directory = $root . DIRECTORY_SEPARATOR . $code;
    if (is_link($directory)) {
        return false;
    }
    if (file_exists($directory) && realpath($directory) !== $directory) {
        return false;
    }
    return $directory;
}

/**
 * Check a stored staticsync path before using it beneath the archive root.
 *
 * @param string $path Relative resource file path.
 * @return bool Whether the path has only ordinary components.
 */
function offline_archive_valid_relative_path(string $path): bool
{
    if ($path === '' || str_contains($path, '\\') || str_starts_with($path, '/')) {
        return false;
    }
    foreach (explode('/', $path) as $part) {
        if ($part === '' || $part === '.' || $part === '..') {
            return false;
        }
    }
    return true;
}

/**
 * Create a destination inside an archive without following directory symlinks.
 *
 * @param string $archive_directory Validated archive directory.
 * @param string $relative_directory Relative staticsync directory, or a dot for the root.
 * @return string|false Safe destination directory.
 */
function offline_archive_prepare_destination(string $archive_directory, string $relative_directory): string|false
{
    if (is_link($archive_directory) || !is_dir($archive_directory)) {
        return false;
    }
    if ($relative_directory === '.') {
        return $archive_directory;
    }
    if (!offline_archive_valid_relative_path($relative_directory)) {
        return false;
    }

    $directory = $archive_directory;
    foreach (explode('/', $relative_directory) as $part) {
        $directory .= DIRECTORY_SEPARATOR . $part;
        if (is_link($directory)) {
            return false;
        }
        if (!is_dir($directory) && !mkdir($directory, 0755)) {
            return false;
        }
    }
    return $directory;
}

/**
 * Determine whether the request action is available for an archived resource.
 *
 * @param array $resource Resource data from get_resource_data().
 * @return bool Whether the user may ask an archive operator to restore this resource.
 */
function offline_archive_can_request_restore(array $resource): bool
{
    return (int) $resource['archive'] === 2
        && empty($resource['pending_restore'])
        && !checkperm('i')
        && in_array(get_resource_access($resource['ref']), [RESOURCE_ACCESS_FULL, RESOURCE_ACCESS_RESTRICTED], true);
}

/**
 * Suppress duplicate notifications from the same user for five minutes.
 *
 * @param int $ref Resource reference.
 * @return bool Whether the user recently submitted a request for this resource.
 */
function offline_archive_recent_request(int $ref): bool
{
    global $userref, $lang;

    return (bool) ps_value(
        'SELECT 1 AS value FROM resource_log WHERE resource = ? AND user = ? AND notes = ?
            AND date >= DATE_SUB(NOW(), INTERVAL 5 MINUTE) LIMIT 1',
        ['i', $ref, 'i', $userref, 's', $lang['offline_archive_resource_log_restore_request']],
        0
    );
}

/**
 * Run any outstanding offline archive jobs
 *
 * @param bool $showoutput  Display progress?
 *
 * @return bool|array  TRUE if ok, array of messages if any errors encountered
 *
 */
function offline_archive_run_jobs($showoutput = false)
    {
    global $lang;
    if ($GLOBALS["offline_archive_archivepath"] == "")
        {
        return ["No archive location configured, please add in plugin configuration page"];
        }

    $archive_errors = [];
    $restore_errors = [];
    if($showoutput)
        {
        echo " - Checking for pending archive jobs..\n";
        }
    $pendingarchivejob=ps_query("SELECT archive_code, archive_date, archive_status FROM offline_archive WHERE archive_status=0 LIMIT 0,1");

    if(count($pendingarchivejob)<1)
        {
        if($showoutput)
            {
            echo " - There are no outstanding archive jobs\n";
            }
        }
    else
        {
        $archivecode=$pendingarchivejob[0]["archive_code"];
        $archive_directory = offline_archive_directory($archivecode);
        if ($archive_directory === false) {
            $archive_errors[] = "Invalid archive directory for pending job";
        } else {
        if($showoutput)
            {
            echo " - Found pending archive job: " . $archivecode . "\n";
            echo " - Checking for resources with the archive pending status..\n";
            }
        $resourcestoarchive=ps_query("SELECT ref,file_extension,file_path FROM resource WHERE archive='1'");

        if(count($resourcestoarchive)<1)
            {
            ps_query("UPDATE offline_archive SET archive_status=2 WHERE archive_code= ?", ['s', $archivecode]);
            if($showoutput)
                {
                echo " - There are no resources pending archive\n";
                }
            }
        else
            {
            if (!is_dir($archive_directory) && !mkdir($archive_directory, 0755)) {
                $archive_errors[] = "Failed to create archive directory";
            } else {
            foreach ($resourcestoarchive as $resourcetoarchive)
                {
                $ref=$resourcetoarchive["ref"];
                $extension=$resourcetoarchive["file_extension"];
                $relative_directory = '.';
                if ($resourcetoarchive['file_path'] !== null && $resourcetoarchive['file_path'] !== '')
                    {
                    if (!offline_archive_valid_relative_path($resourcetoarchive['file_path'])) {
                        $archive_errors[] = "Invalid file path for resource #" . $ref;
                        continue;
                    }
                    $relative_directory=dirname($resourcetoarchive["file_path"]);
                    $origfilepath=$GLOBALS["syncdir"] . "/" . $resourcetoarchive["file_path"];
                    }
                else
                    {
                    $origfilepath=get_resource_path($ref,true,"",false,$extension);
                    }
                $destinationdir = $relative_directory === '.'
                    ? $archive_directory : $archive_directory . '/' . $relative_directory;

                if($showoutput)
                    {
                    echo " - archive file - copying from :-\n   " . $origfilepath . "\nto\n   " . $destinationdir . "\n";
                    echo " - creating " . $destinationdir . " if does not exist\n";
                    }
                if(!file_exists($origfilepath))
                    {
                    $errortext = "Failed to find resource file for resource #" . $ref . ". Skipping resource";
                    if($showoutput)
                        {
                        echo " - " . $errortext . "\n";
                        }
                    $archive_errors[] = $errortext;
                    continue;
                    }
                $filename=basename($origfilepath);
                $destinationfile=$destinationdir . "/" . $filename;
                $safe_destination = offline_archive_prepare_destination(
                    $archive_directory,
                    $relative_directory
                );
                if ($safe_destination === false || is_link($destinationfile)) {
                    $archive_errors[] = "Unsafe archive destination for resource #" . $ref;
                    continue;
                }
                if($GLOBALS["offline_archive_preservedate"])
                    {$modtime=filemtime($origfilepath);}
                copy($origfilepath,$destinationfile);
                if (file_exists($destinationfile))
                    {
                    if($GLOBALS["offline_archive_preservedate"])
                        {touch($destinationfile,$modtime);}
                    if($showoutput)
                        {
                        echo " - Successfully copied resource id #" . $ref. ". Deleting original file.\n";
                        }
                    // OK to delete existing file
                    try_unlink($origfilepath);

                    // Add archive code to resource metadata
                    update_field($ref,$GLOBALS["offline_archive_archivefield"],$archivecode);
                    ps_query("UPDATE resource SET archive='2' WHERE ref= ?", ['i', $ref]);
                    resource_log($ref,"s",0,$lang['offline_archive_resource_log_archived'] . $archivecode,1,2);
                    }
                else
                    {
                    // Copy failed - generate warning
                    $errortext = "Failed to copy resource id #" . $ref . ". Failed to copy to destination: " . $destinationdir;
                    if($showoutput)
                        {
                        echo " - " . $errortext . "\n";
                        }
                    $archive_errors[] = $errortext;
                    }

                }
                ps_query("UPDATE offline_archive SET archive_status=2 WHERE archive_code= ?", ['s', $archivecode]);
            }
            } // Finish archive
        }
        } // End of archive section

    //  Check for restore jobs
    if($showoutput)
        {
        echo " - Checking for pending restore jobs..\n";
        }
    $pendingrestores=ps_query("SELECT ref,file_extension,file_path FROM resource WHERE pending_restore=1");
    if(count($pendingrestores)==0)
        {
        if($showoutput)
            {
            echo " - There are no resources marked for restoration from archive\n";
            }
        }
    else
        {
        if($showoutput)
            {
            echo " - Found resources marked for restoration from archive\n";
            }
        foreach($pendingrestores as $pendingrestore)
            {
            $ref=$pendingrestore["ref"];
            $extension=$pendingrestore["file_extension"];

            if($showoutput)
                {
                echo " - Attempting to restore resource #" . $ref . "\n";
                }

            $archivecode = get_data_by_field($ref,$GLOBALS["offline_archive_archivefield"]);
            if(trim($archivecode) == "")
                {
                $restore_errors[]="Invalid archive code found\n";
                continue;
                }

            $archivepath=offline_archive_directory((string) $archivecode);
            if ($archivepath === false) {
                $restore_errors[] = "Invalid archive directory for resource #" . $ref;
                continue;
            }
            if($showoutput)
                {
                echo " - Checking for archive folder at " . $archivepath . "\n";
                }
            if (is_dir($archivepath))
                {
                if($showoutput)
                    {
                    echo " - Found archive folder\n";
                    }
                //Found archive folder - look for file
                if ($pendingrestore["file_path"]!="")
                    {
                    if (!offline_archive_valid_relative_path($pendingrestore['file_path'])) {
                        $restore_errors[] = "Invalid file path for resource #" . $ref;
                        continue;
                    }
                    $origdirname=dirname($pendingrestore["file_path"]);
                    if($GLOBALS["offline_archive_restorepath"] != "")
                        {
                        $dirpath=$GLOBALS["offline_archive_restorepath"] . "/" . $pendingrestore["file_path"];
                        //Check if has been restored/rearchived before in which case we need to remove duplicate restore folder prefix
                        if(strpos($pendingrestore["file_path"],$GLOBALS["offline_archive_restorepath"])===0)
                            {
                            if($showoutput)
                                {
                                echo " - Resource has been restored/rearchived before - we need to remove any duplicate restore folder prefix \n";
                                }
                            $dirpath=substr($dirpath,strlen($GLOBALS["offline_archive_restorepath"])+1);
                            }
                        }
                    else
                        {
                        $dirpath=$pendingrestore["file_path"];
                        }

                    $restorefile=$GLOBALS["syncdir"] . "/" . $dirpath;
                    $restoredir=dirname($restorefile);
                    if (!is_dir($restoredir)){mkdir($restoredir, 0755, true);}
                    $archivedir=$archivepath . "/" . $origdirname;
                    }
                else
                    {
                    $restorefile = get_resource_path($ref, true, '', false, $extension, for_write: true);
                    $archivedir=$archivepath;
                    }
                $filename=basename($restorefile);
                $archivefile=$archivedir . "/" . $filename;
                // Older managed SVGs were archived with their original extension.
                $binary_suffix = '_' . strtolower($extension) . '.bin';
                if (
                    (string) $pendingrestore['file_path'] === ''
                    && in_array(strtolower($extension), SVG_EXTENSIONS, true)
                    && !file_exists($archivefile)
                    && str_ends_with($filename, $binary_suffix)
                ) {
                    $archivefile = substr($archivefile, 0, -strlen($binary_suffix)) . '.' . $extension;
                }
                if($showoutput)
                    {
                    echo " - Checking for archive file at " . $archivefile . "\n";
                    }
                if (file_exists($archivefile))
                    {
                    // OK to copy to original location
                    if($showoutput)
                        {
                        echo " - Found archive file, copying to " . $restorefile . "\n";
                        }
                    if($GLOBALS["offline_archive_preservedate"])
                        {$modtime=filemtime($archivefile);}
                    if (store_resource_file($archivefile, $restorefile)) {
                        if ((string) $pendingrestore['file_path'] === '') {
                            retire_legacy_svg($restorefile, $extension);
                        }
                        if($GLOBALS["offline_archive_preservedate"])
                            {touch($restorefile,$modtime);}
                        if($showoutput)
                            {
                            echo " - Successfully restored resource id #" . $ref. "\n";
                            }
                        ps_query("UPDATE resource SET archive='0', pending_restore=0 WHERE ref= ?", ['i', $ref]);
                        if ($pendingrestore["file_path"]!="")
                            {
                            if($showoutput)
                                {
                                echo " - Staticsync file - updating file_path\n";
                                }
                            ps_query("UPDATE resource SET file_path= ? WHERE ref= ?", ['s', $dirpath, 'i', $ref]);
                            }
                        resource_log($ref,"s",0,$lang['offline_archive_resource_log_restored'],2,0);
                        }
                    else
                        {
                        // Copy failed - generate warning
                        $restore_errors[]="Failed to restore resource id #" . $ref . ". Failed to restore to destination: " . $destinationdir . "\n";
                        }
                    }
                else
                    {
                    // Failed to find archive file, on to next
                    $restore_errors[]="Failed to find archive file at " . $archivefile . "\n";
                    }
                }
            else
                {
                // Failed to find archive folder, on to next
                $restore_errors[]="Failed to find archive at " . $archivepath . "\nPlease ensure correct archive folder/tape/disk is present";
                }
            }
        }
    if(count($archive_errors) > 0 || count($restore_errors) > 0)
        {
        return array_merge($archive_errors,$restore_errors);
        }

    return true;
    }

/**
 * Cancel a pending archive restore for an archive operator and record the change.
 *
 * @param int $ref Archived resource reference.
 * @return bool Whether a pending restore was cancelled.
 */
function offline_archive_cancel_restore(int $ref): bool
{
    if ($ref < 1 || !checkperm('i')) {
        return false;
    }
    ps_query('UPDATE resource SET pending_restore = 0 WHERE ref = ? AND pending_restore = 1', ['i', $ref]);
    if (sql_affected_rows() < 1) {
        return false;
    }
    resource_log($ref, '', 0, $GLOBALS['lang']['offline_archive_resource_log_restore_removed'], '', '');
    return true;
}
