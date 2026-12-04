<?php
# Deutsch
# Sprachdatei für das Transform Plugin
# -------
#
#
# Resource log - actions
$lang['transform']="Bildbearbeitung";
$lang['transformimage']="Bildbearbeitung";
$lang['transformed']="Bild bearbeitet";
$lang['transformblurb']="Um das Bild zu beschneiden, positionieren Sie den Mauszeiger über dem Bild und klicken eine Ecke des neunen Bildzuschnittes an. Sie können nun die Auswahlmaske bei gedrückter Maustaste in alle Richtungen ziehen. Wenn Sie mit der Auswahl des Bildzuschnittes fertig sind, vergeben Sie dafür im Feld Name einen eindeutigen Dateinamen und klicken Sie auf Kopie speichern oder Download. Optional kann das Seitenverhältnis auch über die Felder Breite und/oder Höhe skaliert werden.<br /><br /><strong>Es muss keine Option zur Skalierung ausgewählt werden!</strong> Ohne Angabe von Breite und Höhe bleibt das Seitenverhältnis unverändert.";
$lang['transformblurb-original']="Um das Bild zu beschneiden, positionieren Sie bitte den Mauszeiger über dem Bild und klicken eine Ecke des neunen Bildzuschnittes an. Sie können nun die Auswahlmaske bei gedrückter Maustaste in alle Richtungen ziehen. Wenn Sie mit der Auswahl des Bildzuschnittes fertig sind, können Sie die veränderte Originaldatei speichern. Optional kann das Seitenverhältnis auch über die Felder Breite und/oder Höhe skaliert werden.<br /><br /><strong>Es muss keine Option zur Skalierung ausgewählt werden!</strong> Ohne Angabe von Breite und Höhe bleibt das Seitenverhältnis unverändert.";
$lang['width']="Breite";
$lang['height']="Höhe";
$lang['px']="px";
$lang['noimagefound']="Fehler: Keine Bilddatei gefunden!";
$lang['scaled']="Skaliert";
$lang['cropped']="Zugeschnitten";
$lang['nonnumericcrop']="Fehler: Nicht-numerischer Zuschnitt erforderlich!";
$lang['description_for_alternative_file']="Beschreibung";
$lang['errorspecifiedbiggerthanoriginal']="Fehler: Die angegebene Breite oder Höhe ist größer als die der Originaldatei!";
$lang['errormustchoosecropscale']="Fehler: Sie müssen einen Zuschnittsbereich festlegen oder eine Skalierung definieren!";
$lang['savealternative']="Kopie speichern";
$lang['rotation']="Rotation";
$lang['rotation0']="Keine";
$lang['rotation90']="90 Grad UZ";
$lang['rotation180']="180 Grad UZ";
$lang['rotation270']="90 Grad GUZ";
$lang['fliphorizontal']="Horizontal spiegeln";
$lang['transform_original']="Original bearbeiten";
$lang['priorversion']="Vorherige Version";
$lang['replaced']="Ersetzt";
$lang['replaceslideshowimage']="Bilder der Dia-Show ersetzen";
$lang['slideshowsequencenumber']="Nummerierung der Reihenfolge (1, 2, 3 etc.)";
$lang['transformcrophelp']="Klicken Sie mit gedrückter Maustaste auf das Bild und bewegen Sie anschließend den Mauszeiger, um eine Auswahlmaske zu definieren.";
$lang['originalsize']="Originalgröße";
$lang['allow_upscale']="Hochskalierung";
$lang['batchtransform']="Stapelverarbeitung";
$lang['batchtransform-introtext']="WARNUNG: Die Ausführung dieses Befehls bewirkt eine dauerhafte Veränderung Ressource!";
$lang['error-crop-imagemagick-not-configured']="Fehler: ImageMagick zum Zuschneiden nicht konfiguriert. Bitte kontaktieren Sie den Administrator.";
$lang['no_resources_found']="Keine Ressource gefunden!";
$lang['batch_transforming_collection']="Stapelverarbeitung der Kollektion %col"; # %col will be replaced with the collection id
$lang['not-transformed']="Bearbeitung nicht möglich: Kein Zugriff!";
$lang['error-unable-to-rename']="Fehler: Die Datei der bearbeiteten Ressource %res konnte nicht umbenannt werden!"; # %res will be replaced with the resource id
$lang['error-transform-failed']="Fehler: Keine Bearbeitung der Ressource %res möglich!"; # %res will be replaced with the resource id
$lang['transform_summary']="Zusammenfassung";
$lang['resources_in_collection-1']="1 Ressource in der Kollektion.";
$lang['resources_in_collection-2']="%qty Ressourcen in der Kollektion."; # %qty will be replaced with the quantity of resources in collection
$lang['resources_transformed_successfully-0']="0 Ressourcen erfolgreich bearbeitet.";
$lang['resources_transformed_successfully-1']="1 Ressource erfolgreich bearbeitet.";
$lang['resources_transformed_successfully-2']="%qty Ressourcen erfolgreich bearbeitet."; # %qty will be replaced with the quantity of transformed resources
$lang['errors-1']="1 Fehler!";
$lang['errors-2']="%qty Fehler!"; # %qty will be replaced with the quantity of errors

$lang['transform_configuration']="Konfiguration der Bildbearbeitung";
$lang['cropper_debug']="ImageMagick debuggen";
$lang['output_formats']="Ausgabeformate";
$lang['input_formats']="Eingabeformate";
$lang['custom_filename']="Eigener Dateiname";
$lang['allow_rotation']="Rotation";
$lang['allow_transform_original']="Original bearbeiten";
$lang['use_repage']="Benutze 'repage'";
$lang['enable_batch_transform']="Stapelverarbeitung";
$lang['cropper_enable_alternative_files']='Speichern als alternative Dateien erlauben';
$lang['enable_replace_slideshow']='Ersetzen der Dia-Show erlauben';

$lang["imagetools"]='Bildwerkzeuge';
$lang["imagetoolstransform"]='Bildwerkzeuge - Transformieren';
$lang["imagetoolstransformoriginal"]='Bildwerkzeuge - Ursprüngliches transformieren';
$lang["tweaked"]='Angepasst';
$lang["error-dimension-zero"]='Fehler: Die Vorschau des transformierten Bildes hat eine berechnete Breite/Höhe von Null.';
$lang["cropper_restricteduse_groups"]='Einschränkung auf nur Skalierung (keine Dreh- oder Zuschneideoptionen) für die ausgewählten Gruppen';
$lang["transformblurbrestricted"]='Wählen Sie eine Breite und/oder Höhe, um das Bild neu zu skalieren. Wenn Sie fertig sind, wählen Sie einen Namen und ein Format für die neue Datei und klicken Sie auf "Herunterladen"';
$lang["cropper_resolutions"]='Voreingestellte Auflösungsänderungen z.B. 72,300. Wenn diese Werte festgelegt werden, stehen sie den Benutzern zur Auswahl als eingebettete Dateiauflösung zur Verfügung';
$lang["cropper_resolution_select"]='Wählen Sie aus der voreingestellten Auflösung (PPI) aus.<br>Lassen Sie das Feld leer, um den Originalauflösungswert zu verwenden';
$lang["cropper_quality_select"]='Erlaube dem Benutzer, die Qualität der resultierenden Datei auszuwählen (nur JPG/PNG)';
$lang["cropper_srgb_option"]='Option hinzufügen, um die Verwendung des sRGB-Profils zu erzwingen';
$lang["cropper_jpeg_rgb"]='Erzwinge sRGB (überschreibt Benutzeroption)';
$lang["cropper_use_srgb"]='Verwenden Sie sRGB';
$lang["transform-recrop"]='Bitte übersetzen: Bild neu zuschneiden';
$lang["transform_update_preview"]='Vorschau aktualisieren';
$lang["transform_preset_sizes"]='Aus vordefinierten Zielgrößen auswählen';
$lang["error_crop_invalid"]='Bitte wählen Sie einen Bereich des Bildes aus';
$lang["transform_preview_gen_error"]='Fehler beim Generieren der Transformationsvorschau.';
$lang["plugin-transform-title"]='Bildwerkzeuge (transformieren)';
$lang["plugin-transform-desc"]='Ermöglicht die Erstellung von zugeschnittenen und skalierten alternativen Bildern (Cropper.js mit Mobilunterstützung)';
$lang["use_system_icc_profile_config"]='Systemkonfiguration für die ICC-Profilverarbeitung verwenden. Überschreibt die oben genannten sRGB-Optionen.';
$lang["cropper_preset_sizes"] = 'Vordefinierte Größen';
$lang["page-title_transform_collection_transform"] = 'Ressource transformieren';
$lang["page-title_transform_crop"] = 'Zuschneiden Ressource';
$lang["page-title_transform_setup"] = 'Transform-Plugin einrichten';
$lang["use_filename_as_title"] = 'Dateiname als Titel verwenden';

$lang["error-resolution-zero"] = 'Fehler: Das Originalbild hat eine berechnete Breite/Höhe von null.';
$lang["error-preview-missing"] = 'Fehler: Vorschau-Bild konnte nicht gefunden werden';