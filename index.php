<?php

/**
 * ============================================================================
 * BITRIX24 CUSTOM FIELDS MIGRATION SCRIPT
 * ============================================================================
 * This script fetches leads in batches, checks specific custom fields, 
 * and migrates their data into new custom fields.
 * Includes rate-limiting (anti-ban), infinite execution time, and logging.
 * ============================================================================
 */

// 1. Prevent script timeout and continue execution even if the user disconnects
ignore_user_abort(true);
set_time_limit(0);
ini_set('memory_limit', '256M');

// 2. Initialize Logging System
$log_file = __DIR__ . '/lead_migration_log.txt';

function writeLog($message) {
    global $log_file;
    $timestamp = date('Y-m-d H:i:s');
    // Append the message to the log file with a timestamp
    file_put_contents($log_file, "[$timestamp] $message" . PHP_EOL, FILE_APPEND);
}

// Turn on output buffering for real-time browser rendering
if (ob_get_level() == 0) ob_start();

// Your Bitrix24 Webhook URL
$webhook_url = "https://test.vortexwebre.com/rest/1/z2wkpqh8m3sp870k/";

// Helper function to call Bitrix24 REST API
function callBitrix24($method, $params = []) {
    global $webhook_url;
    $url = $webhook_url . $method . '.json';
    
    $ch = curl_init();
    curl_setopt($ch, CURLOPT_URL, $url);
    curl_setopt($ch, CURLOPT_POST, 1);
    curl_setopt($ch, CURLOPT_POSTFIELDS, http_build_query($params));
    curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
    
    // Optional: Ignore SSL warnings if testing on local/dev environments
    // curl_setopt($ch, CURLOPT_SSL_VERIFYPEER, false);
    
    $response = curl_exec($ch);
    curl_close($ch);
    
    return json_decode($response, true);
}

$start = 0; // Pagination offset
$total_updated = 0;

$start_msg = "Started checking and updating leads...";
echo "<h3>$start_msg</h3>";
writeLog("==================================================");
writeLog($start_msg);
ob_flush(); flush();

// 3. Loop through all leads in batches of 50 using pagination
while ($start !== null) {
    
    writeLog("Fetching batch starting at offset: $start");

    // Call crm.lead.list and retrieve only the required custom fields to save memory
    $leads_response = callBitrix24('crm.lead.list', [
        'select' => [
            'ID', 
            'UF_CRM_1772435080164', // Source Field 1
            'UF_CRM_1772437152077', // Source Field 2
            'UF_CRM_1772437314541'  // Source Field 3
        ],
        'start' => $start
    ]);

    if (isset($leads_response['result'])) {
        $leads = $leads_response['result'];

        // Iterate through each lead in the current batch
        foreach ($leads as $lead) {
            $lead_id = $lead['ID'];
            $update_fields = [];

            // Condition 1: Map Source 1 to Target 1
            if (!empty($lead['UF_CRM_1772435080164'])) {
                $update_fields['UF_CRM_1772437482831'] = $lead['UF_CRM_1772435080164'];
            }
            
            // Condition 2: Map Source 2 to Target 2
            if (!empty($lead['UF_CRM_1772437152077'])) {
                $update_fields['UF_CRM_1772437521475'] = $lead['UF_CRM_1772437152077'];
            }
            
            // Condition 3: Map Source 3 to Target 3
            if (!empty($lead['UF_CRM_1772437314541'])) {
                $update_fields['UF_CRM_1772437542661'] = $lead['UF_CRM_1772437314541'];
            }

            // 4. Trigger the update API only if there is data to migrate
            if (!empty($update_fields)) {
                $update_response = callBitrix24('crm.lead.update', [
                    'id' => $lead_id,
                    'fields' => $update_fields
                ]);
                
                // Check if update was successful
                if (isset($update_response['result']) && $update_response['result']) {
                    $success_msg = "Lead ID $lead_id successfully updated.";
                    echo "<b>$success_msg</b><br>";
                    writeLog($success_msg);
                    $total_updated++;
                } else {
                    // Log the error if the API fails for this specific lead
                    $error_msg = "FAILED to update Lead ID $lead_id. Response: " . json_encode($update_response);
                    echo "<span style='color:red;'>$error_msg</span><br>";
                    writeLog("ERROR: " . $error_msg);
                }
                
                // Push real-time output to the browser
                ob_flush(); flush(); 
                
                // 5. Rate Limit Protection (Anti-Ban)
                // Bitrix REST API limits calls to 2 per second. Adding a 0.5-second delay.
                usleep(500000); 
            }
        }
    }

    // 6. Pagination handling: Check if there are more leads to fetch
    if (isset($leads_response['next'])) {
        $start = $leads_response['next'];
    } else {
        $start = null; // No more leads, exit loop
    }
}

$end_msg = "Process Complete! Total Leads Updated: $total_updated";
echo "<h3>$end_msg</h3>";
writeLog($end_msg);
writeLog("==================================================");
ob_flush(); flush();

?>