<?php


$lang["openai_gpt_temperature"]='Δειγματοληψία θερμοκρασίας μεταξύ 0 και 1 (υψηλότερες τιμές σημαίνουν ότι το μοντέλο θα αναλάβει περισσότερους κινδύνους)';
$lang["openai_gpt_max_tokens"]='Μέγιστα tokens';
$lang["openai_gpt_advanced"]='ΠΡΟΕΙΔΟΠΟΙΗΣΗ - Αυτή η ενότητα είναι για δοκιμαστικούς σκοπούς μόνο και δεν πρέπει να αλλάζεται σε λειτουργικά συστήματα. Η αλλαγή οποιασδήποτε από τις επιλογές του πρόσθετου εδώ θα επηρεάσει τη συμπεριφορά όλων των πεδίων μεταδεδομένων που έχουν διαμορφωθεί. Αλλάξτε με προσοχή!';
$lang["openai_gpt_system_message"]='Αρχικό κείμενο μηνύματος συστήματος. Οι θέσεις %%IN_TYPE%% και %%OUT_TYPE%% θα αντικατασταθούν από \'text\' ή \'json\' ανάλογα με τους τύπους πεδίων πηγής/στόχου';
$lang["openai_gpt_api_key"]='Κλειδί API του OpenAI. Αποκτήστε το κλειδί API από <a href=\'https://openai.com/api\' target=\'_blank\' >https://openai.com/api</a>';
$lang["plugin-openai_gpt-title"]='Ενσωμάτωση OpenAI API GPT';
$lang["plugin-openai_gpt-desc"]='Το OpenAI δημιούργησε μεταδεδομένα. Μεταφέρει τα διαμορφωμένα δεδομένα πεδίου στο API του OpenAI και αποθηκεύει τις επιστρεφόμενες πληροφορίες.';
$lang["openai_gpt_model_override"]='Το μοντέλο έχει κλειδωθεί στην παγκόσμια διαμόρφωση σε: [model]';
$lang["openai_gpt_processing_multiple_resources"]='Πολλαπλοί πόροι';
$lang["openai_gpt_processing_resource"]='Πόρος [resource]';
$lang["openai_gpt_processing_field"]='Επεξεργασία AI για το πεδίο \'[field]\'';
$lang["openai_gpt_language"] = 'Γλώσσα εξόδου';
$lang["openai_gpt_language_user"] = 'Η γλώσσα του τρέχοντος χρήστη';
$lang["openai_gpt_overwrite_data"] = 'Θα αντικατασταθούν τα υπάρχοντα δεδομένα στα ρυθμισμένα πεδία;';
$lang["openai_gpt_title"] = 'Επεξεργασία μεταδεδομένων OpenAI/Ollama';
$lang["openai_gpt_intro"] = 'Προσθέτει μεταδεδομένα που δημιουργούνται περνώντας υπάρχοντα δεδομένα ή μια προεπισκόπηση πόρου στην OpenAI API (ή συμβατή, όπως η Ollama) με μια προσαρμόσιμη προτροπή. Ανατρέξτε στην <a href=\'https://platform.openai.com/docs/introduction\' target=\'_blank\'>τεκμηρίωση της OpenAI</a> για περισσότερες λεπτομέρειες.';
$lang["property-openai_gpt_prompt"] = 'Προτροπή Επεξεργασίας Τεχνητής Νοημοσύνης';
$lang["property-openai_gpt_input_field"] = 'Είσοδος Επεξεργασίας Τεχνητής Νοημοσύνης';
$lang["openai_gpt_model"] = 'OpenAI μοντέλο προς χρήση (π.χ. \'gpt-6-luna\')';
$lang["property-gpt_source"] = 'GPT Source';
$lang["openai_gpt"] = 'OpenAI GPT';
$lang["openai_gpt_process_existing"] = 'Επεξεργασία υπαρχόντων πεδίων AI';
$lang["openai_gpt_process_existing_configure"] = 'Ρυθμίστε εργασία για την επεξεργασία υπαρχόντων πεδίων AI';
$lang["openai_gpt_process_existing_field_ref"] = 'Πεδίο AI';
$lang["openai_gpt_process_existing_overwrite"] = 'Επικαλύψτε';
$lang["openai_gpt_process_existing_field_ref_help"] = 'Αυτό είναι το πεδίο στόχος που πρέπει να ενημερωθεί.';
$lang["openai_gpt_process_existing_collection_refs_help"] = 'Η ρύθμιση αυτής της επιλογής θα σημαίνει ότι μόνο οι πόροι στις αναφερόμενες συλλογές θα επεξεργαστούν. Εάν δεν καθοριστούν συλλογές, τότε ΟΛΟΙ οι κατάλληλοι πόροι θα επεξεργαστούν. Οι συλλογές μπορούν να καθοριστούν χρησιμοποιώντας μια λίστα διαχωρισμένη με κόμματα καθώς και εύρη π.χ. 100,105,110-115';
$lang["openai_gpt_process_existing_overwrite_help"] = 'Η ρύθμιση αυτής της επιλογής θα σημαίνει ότι οποιαδήποτε υπάρχουσα δεδομένα στο πεδίο στόχο θα αντικατασταθούν. Σημειώστε ότι αν η αντικατάσταση είναι ενεργοποιημένη και το πεδίο εισόδου δεν περιέχει δεδομένα, τότε το πεδίο στόχος θα καθαριστεί.';
$lang["openai_gpt_limit_warning"] = 'ΠΡΟΕΙΔΟΠΟΙΗΣΗ - Το όριο του token έχει ξεπεραστεί, επομένως οι περαιτέρω κλήσεις API του OpenAI δεν θα λειτουργούν. Τα πεδία GPT δεν θα επεξεργαστούν.';
$lang["openai_gpt_limit_warning_short"] = 'ΠΡΟΕΙΔΟΠΟΙΗΣΗ - Το όριο του token έχει ξεπεραστεί, επομένως τα πεδία GPT δεν θα επεξεργαστούν.';
$lang["openai_gpt_usage_days"] = 'Χρήση κωδικών τις τελευταίες %%DAYS%% ημέρες';
$lang["openai_gpt_token_limit"] = 'Όριο συμβόλων';
$lang["openai_gpt_no_token_limit"] = 'Δεν έχει ρυθμιστεί όριο συμβόλων';
$lang["openai_gpt_configured_limit"] = '%%TOKEN_LIMIT%% ανά %%DAYS%% ημέρες';
$lang["openai_gpt_token_count"] = '%%TOKEN_COUNT%% διακριτικά';
$lang["openai_gpt_provider"] = 'Πάροχος AI';
$lang["openai_gpt_provider_override"] = 'Ο πάροχος έχει κλειδώσει στη παγκόσμια ρύθμιση σε: [provider]';
$lang["ollama_name"] = 'Ollama';
$lang["ollama_model"] = 'Μοντέλο Ollama προς χρήση (π.χ. \'gemma3:12b\')';
$lang["ollama_endpoint"] = 'Τέλειο σημείο πρόσβασης για χρήση (π.χ. http://[IP]:11434/v1/chat/completions';

$lang['openai_gpt_image_search'] = 'Χρησιμοποιήστε προηγμένη αναζήτηση εικόνων OpenAI';
$lang['openai_gpt_image_search_help'] = 'Όταν η είσοδος επεξεργασίας AI είναι η εικόνα προεπισκόπησης, το OpenAI αναζητά στο διαδίκτυο αντίστοιχες εικόνες. Αυτές οι αντιστοιχίες παρέχουν πλαίσιο που βοηθά στην ακριβέστερη αναγνώριση συγκεκριμένων τόπων, ορόσημων και προϊόντων. Μια εργασία εκτός σύνδεσης συμπληρώνει αυτό το πεδίο μετά τη μεταφόρτωση, οπότε τα μεταδεδομένα δεν θα εμφανιστούν αμέσως. Η επεξεργασία απαιτεί την ουρά εργασιών εκτός σύνδεσης και τον προγραμματισμένο εργαζόμενό της.';

$lang['openai_gpt_model_fallback_blank'] = 'Για το OpenAI, θα χρησιμοποιηθεί το [model] επειδή το ρυθμισμένο μοντέλο είναι κενό.';
$lang['openai_gpt_model_fallback_invalid'] = 'Το ρυθμισμένο μοντέλο OpenAI πρέπει να είναι κειμένου. Για το OpenAI, θα χρησιμοποιηθεί το [model] μέχρι να διορθωθεί.';
$lang['openai_gpt_model_fallback_deprecated'] = 'Για το OpenAI, θα χρησιμοποιηθεί το [model] επειδή το ρυθμισμένο μοντέλο είναι παρωχημένο.';
$lang['openai_gpt_model_invalid_override'] = 'Η παράκαμψη μοντέλου OpenAI είναι άκυρη ή κενή και έχει αγνοηθεί. Για το OpenAI, θα χρησιμοποιηθεί το [model].';
