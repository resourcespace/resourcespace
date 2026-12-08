<?php

/**
 * This file contains the configuration settings that have been deprecated.
 * They will be removed in a future release and the code will operate in line with the default values set below and code to handle the non-default case(s) will be removed.
 *
 * **** DO NOT ALTER THIS FILE! ****
 *
 * If you need to change any of the below values, copy them to config.php and change them there, although as these options will be removed in a future release, this is not advised.
 */

// =============================================================================
// Legacy OpenCV facial recognition
// =============================================================================

// Superseded by the AI Faces - InsightFace plugin (faces). Existing OpenCV installations can still use these settings.
$facial_recognition = false;

// Dynamic keyword list field ID used to store detected or suggested person names.
$facial_recognition_tag_field = null;

// Directory for facial recognition models and data. Prefer a location outside the web root; create it first if it is
// outside $storagedir.
$facial_recognition_face_recognizer_models_location = '';

// Metadata field ID which can mark a resource as being part of the training set. Note: all facial recognition resource
// annotations will be used (i.e. you can't pick annotations). This is important because tagging e.g. the side of a
// face or the back of a head may be useful for users but using those annotations to train the software will pollute
// your training set and make facial recognition ineffective. Set this to -1 to override and use all annotations
$facial_recognition_mark_for_training_field = 0;
