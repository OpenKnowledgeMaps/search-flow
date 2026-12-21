<?php
include_once dirname(__FILE__) . '../../../php/load-config.php';
include_once dirname(__FILE__) . '../../../php/get-params.php';
include_once dirname(__FILE__) . '../../../conf/config.php';
require_once __DIR__ . '/../../php/normalize-string.php';
require_once __DIR__ . '/../../php/sanitize-string.php';
require_once __DIR__ . '/../../php/proof-of-work.php';

/**
 * Connect objects with configuration and get the
 * necessary settings from these objects
 */
$ini_array = loadConfigFile();
$is_debug = loadConfigOption($ini_array, "debug", "general");
$searchflow_path = loadConfigOption($ini_array, "searchflow_path", "general");
$search_form_page = $search_flow_config["search_form_page"];
$headstart_path = loadConfigOption($ini_array, "headstart_path", "general");
$enable_get_requests = loadConfigOption($ini_array, "enable_get_requests", "general");
$vis_page = $search_flow_config["vis_page"];
$filter_options = $search_flow_config["filter_options"];

/**
 * This function allows to output logs to the BROWSER console.
 * @param mixed $data - data that should be displayed in a browser.
 * @return void - This function is not returning anything.
 */
function logToConsole($data)
{
    $output = $data;
    if (is_array($output)) {
        // $output = implode(',', $output);
        $output = http_build_query($output, '', ', ');
    }
    echo "<script>console.log('Debug Objects: " . $output . "' );</script>";
}

/**
 * The function accepts a value of any type. If the value is a string,
 * it passes it to the normalize_and_sanitize function and returns
 * the result of its work (a string without HTML encoding and tags).
 * @param mixed $value - Some value
 * @return mixed - Initial value or formatted string
 */
function normalize_and_sanitize(mixed $value): mixed {
    if (is_string($value)) {
        $processed_value = normalize_string($value);
        $processed_value = sanitize_string($processed_value, true);
        return $processed_value;
    }

    if (is_array($value)) {
        return array_map("normalize_and_sanitize", $value);
    }

    return $value;
}

/**
 * This fixes a bug in iOS Safari where an inactive tab would forget
 * the post parameters - usually when the user opens a different tab
 * while waiting for a map to be created.
 *
 */
$service = getParam("service", INPUT_GET, FILTER_DEFAULT, true);
$service = normalize_and_sanitize($service);

$id_param = getParam("id", INPUT_GET, FILTER_DEFAULT, true);

if (is_string($id_param)) {
    $id_param = normalize_and_sanitize($id_param);
}

if ($id_param === false) {
    $id_param = "";
}

$is_embed = getParam("embed", INPUT_GET, FILTER_VALIDATE_BOOLEAN, true) || $search_flow_config["force_embed"];

if (
    isset($_SESSION['post']) && isset($_SESSION['post'][$id_param]) && isset($_SESSION['post'][$id_param]["unique_id"])
    && $_SESSION['post'][$id_param]["unique_id"] === $id_param
) {
    $_POST = $_SESSION['post'][$id_param];
}

/**
 * This function accepts two arrays: parameters ($params_array) and parameters
 * from $_POST ($post_params). It returns a new array with parameters in json format.
 * This new array contains the parameters that were in the parameters array from $_POST.
 * If parameters from the first received array ($params_array) were not found in the second
 * array ($post_params), they are ignored.
 * @param mixed $params_array - Array of parameters whose occurrence should be checked.
 * @param mixed $post_params - Array of all possible parameters.
 * @return string|null - This function can return a variety of value options:
 * null: If $params_array is null, the function returns null;
 * string: If $output_array is not empty and is successfully encoded into JSON, json_encode returns a string.
 * bool: If json_encode fails to encode the array (for example, if there are encoding
 * problems), the function returns false.
 */
function packParamsJSON($params_array, $post_params)
{

    if ($params_array === null) {
        return null;
    }

    $output_array = array();

    foreach ($params_array as $entry) {
        if (array_key_exists($entry, $post_params)) {
            $output_array[$entry] = $post_params[$entry];
        }
    }

    return json_encode($output_array);
}

/**
 * This function generates the id for the visualization based on an array of strings.
 * @param mixed $string_array - Array with strings;
 * @return string - Visualization id.
 */
function createID($string_array)
{
    $string_to_hash = implode(" ", $string_array);
    return md5($string_to_hash);
}

/**
 * This function forms an array of GET request parameters based on input data and settings.
 * @param mixed $get_query - Query string.
 * @param mixed $service - Service (BASE, PubMed, ORCID, etc.).
 * @param mixed $filter_options - Predefined in the config filter options.
 * @param mixed $get_q_advanced - Advanced query string.
 * @return array<array|string>|array{q: mixed}
 */
function createGetRequestArray($get_query, $service, $filter_options, $get_q_advanced)
{
    global $search_flow_config, $is_embed;

    /**
     * Creation of the array that will be returned back from the function.
     * Also the query string is added into it and advanced query string too,
     * if it is defined
     */
    $ret_array = [
        "q" => $get_query
    ];
    if ($get_q_advanced !== false) {
        $ret_array["q_advanced"] = $get_q_advanced;
    }

    /**
     * Check if parameters related to the $service in $filter_options are exists.
     */
    if (array_key_exists("options_" . $service, $filter_options)) {
        $current_options = $filter_options["options_" . $service];

        /**
         * For each parameter:
         * - If the parameter allows multiple selections, retrieves an array of values with getParam, applying filters.
         * - If the parameter is not an array, treats it as a string.
         * - Parameters are cleared using sanitize_array_with_strings or sanitize_string.
         * - If the value of the parameter is not false, adds it to the array.
         * - If the value is false and the parameter is a time range or a range of years, processes the time parameters
         * from and to, setting default or custom dates.
         */
        foreach ($current_options["dropdowns"] as $options) {
            $param = $options["id"];

            if ($options["multiple"] === true) {
                $param_get = getParam($param, INPUT_GET, FILTER_DEFAULT, true, true, FILTER_REQUIRE_ARRAY);
            } else {
                $param_get = getParam($param, INPUT_GET, FILTER_DEFAULT, true, true);
            }

            $param_get = normalize_and_sanitize($param_get);

            if ($param_get !== false) {
                $ret_array[$param] = $param_get;
            } else {
                if ($options["id"] === "time_range" || $options["id"] === "year_range") {

                    $range = ($options["id"] === "time_range") ? ("time_range") : ("year_range");
                    $is_custom_date = false;

                    $param_from = getParam("from", INPUT_GET, FILTER_DEFAULT, true, true);
                    $param_from = normalize_and_sanitize($param_from);

                    $param_to = getParam("to", INPUT_GET, FILTER_DEFAULT, true, true);
                    $param_to = normalize_and_sanitize($param_to);

                    if ($param_from === false) {
                        $ret_array["from"] = $current_options["start_date"];
                    } else {
                        $ret_array["from"] = $param_from;
                        $is_custom_date = true;
                    }

                    if ($param_to === false) {
                        $date = new DateTime();

                        if (isset($current_options["end_date"])) {
                            $to_date = $current_options["end_date"];
                        } else if ($range === "time_range") {
                            $to_date = $date->format("Y-m-d");
                        } else if ($range === "year_range") {
                            $to_date = $date->format("Y");
                        }

                        $ret_array["to"] = $to_date;
                    } else {
                        $ret_array["to"] = $param_to;
                        $is_custom_date = true;
                    }

                    if ($is_custom_date) {
                        $ret_array[$range] = $is_embed ? "custom-range" : "user-defined";
                    }

                } else if ($options["multiple"] === true) {
                    $id_array = [];
                    foreach ($options["fields"] as $field) {
                        if (isset($field["selected"]) && $field["selected"] === true) {
                            $id_array[] = $field["id"];
                        }
                    }
                    $ret_array[$param] = $id_array;
                } else {
                    $ret_array[$param] = $options["fields"][0]["id"];
                }
            }
        }
    }

    /**
     * Checks for additional optional parameters in $search_flow_config.
     * Retrieves them with getParam and adds them to the array if they are
     * not false and are not q_advanced.
     */
    if (isset($search_flow_config["optional_get_params"][$service])) {
        foreach ($search_flow_config["optional_get_params"][$service] as $optional_param => $optional_param_type) {
            if ($optional_param_type === "array") {
                // force string to array conversion for backward compatibility of GET-API
                $param_get = getParam($optional_param, INPUT_GET, FILTER_DEFAULT, true, true, FILTER_FORCE_ARRAY);
            } else {
                $param_get = getParam($optional_param, INPUT_GET, FILTER_DEFAULT, true, true);
            }

            $param_get = normalize_and_sanitize($param_get);

            // prevent double string sanitization for q_advanced
            if ($param_get !== false && $optional_param != "q_advanced") {
                $ret_array[$optional_param] = $param_get;
            }
        }
    }

    return $ret_array;
}

/**
 * Code below is getting the request type (e.g. GET).
 * Type will be received from the request URL, so it will be sanitized before use.
 */
$request_type = getParam("type", INPUT_GET, FILTER_DEFAULT, true, true);
$request_type = normalize_and_sanitize($request_type);

/**
 * Depending on the service that should be used we are retrieving the query value
 * from the different URL parameters. Then it is sanitizing too.
 */
switch ($service) {
    case "openaire":
        $get_query = getParam("project_id", INPUT_GET, FILTER_DEFAULT, true, true, FILTER_FLAG_NO_ENCODE_QUOTES);
        break;
    case "orcid":
        $get_query = getParam("orcid", INPUT_GET, FILTER_DEFAULT, true, true, FILTER_FLAG_NO_ENCODE_QUOTES);
        break;
    default:
        $get_query = getParam("q", INPUT_GET, FILTER_DEFAULT, true, true, FILTER_FLAG_NO_ENCODE_QUOTES);
        break;
}

$get_query = normalize_string($get_query);
$get_query = sanitize_string($get_query);

/**
 * Retrieving the advanced query from the request too. And sanitizing it.
 */
$get_q_advanced = getParam("q_advanced", INPUT_GET, FILTER_DEFAULT, true, true, FILTER_FLAG_NO_ENCODE_QUOTES);
if (is_string($get_q_advanced)) {
    $get_q_advanced = normalize_string($get_q_advanced);
    $get_q_advanced = sanitize_string($get_q_advanced);
}

/**
 * Defining the variables with default values
 */
$unique_id = "";
$dirty_query = "";
$dirty_q_advanced = "";
$post_array = array();
$has_sufficient_data = false; // Flag that says that all data processed

/**
 * If $_POST array is not empty, then it will be assign to the $post_array variable.
 * And we will get the query (-advance too) string from it.
 */
if (!empty($_POST)) {
    $post_array = $_POST;
    if (array_key_exists("q", $post_array)) {
        $dirty_query = $post_array["q"];
    }
    if (array_key_exists("q_advanced", $post_array)) {
        $dirty_q_advanced = $post_array["q_advanced"];
    }
    if (array_key_exists("orcid", $post_array)) {
        $dirty_query = $post_array["orcid"];
    }
    $has_sufficient_data = true;
}

# this is where the request is translated from GET request to POST
/**
 * If get requests are enabled and the request is GET then post array will be created
 * from it or from the predefined configuration parameters. It is possible only if $service
 * is defined from the $_POST request parameters.
 */
if (
    $enable_get_requests && $request_type === "get"
    && $service !== false && $service !== null
) {

    $post_array = createGetRequestArray($get_query, $service, $filter_options, $get_q_advanced);
    $dirty_query = $get_query;
    $has_sufficient_data = true;
}

/**
 * If all data was provided and script was possible to process everything correctly...
 */
if ($has_sufficient_data) {
    /**
     * Checks that visualization id is not created and creates it using createID function.
     * Or retrieve it from the request parameters.
     */
    if (!isset($post_array["unique_id"])) {
        /**
         * Preparing the query string and date of the visualization creation.
         */
        $query = addslashes(trim(strtolower(strip_tags($dirty_query))));

        $date = new DateTime();
        $post_array["today"] = $date->format('Y-m-d');

        /**
         * Then retrieve an array of mandatory parameters for the specified service and
         * add optional parameters to it, if they exist.
         */
        $params_array = $search_flow_config["params_arrays"][$service];
        if (isset($search_flow_config["optional_get_params"][$service])) {
            foreach ($search_flow_config["optional_get_params"][$service] as $optional_param) {
                foreach ($search_flow_config["optional_get_params"][$service] as $optional_param => $optional_param_type) {
                    $params_array[] = $optional_param;
                }
            }
        }
        if ($service === "base") {
            /**
             * Re-establish historic order for backwards ID compatibility:
             * [from, to, document_types, sorting, min_descsize, repo, coll, vis_type, lang_id, q_advanced, exclude_date_filters, custom_title, custom_clustering].
             */
            $historic_params_order = array("from", "to", "document_types", "sorting", "min_descsize", "repo",
            "coll", "vis_type", "lang_id", "q_advanced", "exclude_date_filters", "custom_title", "custom_clustering");
            $reordered_params = array();
            foreach($historic_params_order as $param) {
                if (isset($post_array[$param])) {
                    $reordered_params[] = $param;
                    }
                }
            foreach($params_array as $param) {
                if (!in_array($param, $reordered_params)) {
                    $reordered_params[] = $param;
                    }
            }
            $params_array = $reordered_params;
        }
        $params_json = packParamsJSON($params_array, $post_array);
        if (!empty($query)) {
            $unique_id = createID(array($query, $params_json));
        }
        if (empty($query)) {
            $unique_id = createID(array($params_json));
        }
        if ($service == "openaire") {
            $query = addslashes(trim(strip_tags($dirty_query)));
            $unique_id = createID(array($query, $params_json));
        }
        $post_array["q"] = $query;
        $post_array["unique_id"] = $unique_id;
        $_SESSION['post'][$unique_id] = $post_array;
    } else {
        $unique_id = $post_array["unique_id"];
    }

    $post_array["service"] = $service;
    $post_array["optradio"] = $service;
    $post_array["embed"] = $is_embed;
    
    $pow_config = $ini_array['proof_of_work'] ?? [];

    $is_exempt = isProofOfWorkExempt($ini_array);
    $search_pow_required = !$is_exempt;

    $difficulty = (int) ($pow_config['difficulty'] ?? 14);

    // Prevent accidental exemptions through configuration
    if ($difficulty < 1 || $difficulty > 256) {
        $difficulty = 14;
    }

    // Create challenge for all services
    $search_pow = createSearchChallenge(
        $service,
        $is_exempt ? 0 : $difficulty,
        (int) ($pow_config['expiration'] ?? 180)
    );

    // Bind exempt challenges to the original client IP
    if ($is_exempt) {
        $_SESSION['search_pow'][$search_pow['challenge']]['exempt_ip']
            = $_SERVER['REMOTE_ADDR'];
    }

    session_write_close();

    $post_data = json_encode($post_array);
}
?>

<script src="<?php echo $searchflow_path ?>js/search.js?v=2026-12-21"></script>
<script src="<?php echo $searchflow_path ?>js/proof-of-work.js?v=2026-12-21"></script>
<script>
    <?php if (isset($post_data)): ?>
        var post_data = <?php echo $post_data; ?>;
    <?php endif; ?>

    var searchPow = <?php echo json_encode(
        $search_pow ?? null
    ); ?>;

    var searchPowRequired = <?php echo json_encode(
        $search_pow_required ?? false
    ); ?>;
</script>


<div id="progress" class="waiting-page center-div">
    <!-- screen while knowledge map is loading -->
    <div id="active_state" class="search_active_state" style="text-align: center;">

        <h3 id="waiting-title" class="waiting-title2"></h3>

        <div id="progressbar"></div>

        <p id="status" class="animated-ellipsis">
        </p>
    </div>

    <!-- screen when knowledge map has failed -->
    <div id="error_state" class="search_error_state nodisplay" style="text-align: left !important;">
        <h3 class="waiting-title" id="error-title" style="color: #e55137;"></h3>
        <p id="error-reason"></p>
        <p id="error-remedy"></p>

        <div id="new_search_form" class="noresults-search-form nodisplay">
            <?php
            if ($service == "openaire") {
            } else { ?>
                <h3 id="try-again-title" class="waiting-title"></h3>
            <?php } ?>
            <?php
            if ($service == "openaire") {
            } else {
                $default_lib = $service;
                $search_query = htmlspecialchars(stripslashes($dirty_query));
                // TODO: right now orcid doens't support options
                $open_options = ($service !== 'orcid');
                if ($is_embed && substr($service, 0, 6) !== "triple") {
                    include(dirname(__FILE__) . '/../search-form/new-search-form.php');
                } else {
                    include(dirname(__FILE__) . '/../search-form/search-form.php');
                }
            }
            ?>
            <script>
                $("#searchform").attr("target", "");
            </script>
        </div>

        <?php if ($service != "openaire") { ?>
            <p id="error-more-info"></p>
        <?php } ?>

        <p id="error-contact"></p>
        <?php
        if ($service == "openaire") {
        } else { ?>
            <p class="try-now" style="text-align: left !important; margin:30px 0 0;">
                <a id="error-resolution-link" class="basic-button nodisplay"></a>
            <p id="error-resolution-countdown" class="error-countdown nodisplay">
                <span class="count-label"></span> <span class="count-value"></span>
            </p>
            </p>
        <?php } ?>
    </div>

</div>

<script>
    const params = new URLSearchParams(location.search);
    var service = params.get("service");
    var unique_id = "<?php echo $unique_id ?? '' ?>";

    if (typeof post_data !== "undefined" && post_data.orcid && service === 'orcid') {
        $("#waiting-title")
            .empty()
            .append("Your knowledge map for ")
            .append(
                $("<span>")
                    .addClass("bold")
                    .text(`researcher ${post_data.orcid}`)
            )
            .append(" is being created!");
    } else {
        $("#waiting-title").html(search_flow_config.waiting_page_texts.waiting_title);
    }

    $("#status").html(search_flow_config.waiting_page_texts.status_waiting);
    $("#try-again-title").html(search_flow_config.waiting_page_texts.try_again_title);

    //If the page is called without any data or the ID/service parameter is missing, redirect to index page            
    if (typeof post_data === "undefined" || unique_id === "" || service === null) {
        errorOccurred();

        const is_triple = typeof service === "string" && service.startsWith("triple");
        const embed_mode = <?php echo $is_embed ? "true" : "false"; ?> && !is_triple;
        let form_address = "<?php echo $search_form_page; ?>";
        if (embed_mode) {
            // best effort: pass all query params to the search box component
            form_address = `embedded_searchbox${window.location.search}`;
        }

        redirectToIndex(form_address, embed_mode, service);
        throw new Error("No post data or ID missing");
    }

    params.set('id', unique_id);
    window.history.replaceState({}, '', `${location.pathname}?${params}`);

    var script = "";
    var vis_page = "<?php echo $vis_page ?>";
    var milliseconds_progressbar = 800;
    var max_length_search_term_short = 115;
    var timeout = 120000;

    var search_aborted = false;
    var error_occurred = false;

    var not_enough_results_links = search_flow_config.waiting_page_options.add_not_enough_results_links;

    var VIS_TYPE_DISPLAY_NAMES = {
        timeline: "streamgraph",
        geomap: "geo map",
    };

    search_flow_config.search_options.options.find(function (item) {
        if (item.id === service) {
            script = item.script;
            milliseconds_progressbar = item.milliseconds_progressbar;
            max_length_search_term_short = item.max_length_search_term_short;
            timeout = item.timeout;
            $(".vis_type_name").text(
                (post_data && VIS_TYPE_DISPLAY_NAMES[post_data.vis_type]) || "knowledge map"
            );
        }
        // this manual injection is necessary at this point because we can't add it in search_options.php as a 
        // normal service, because we don't want it to show up in the search box for now.
        if (service === "openaire") {
            script = "searchOpenAire.php";
            timeout = 240000;
        }
        if (service === "orcid") {
            script = "searchORCID.php";
            timeout = 600000;
        }
        if (service === 'aquanavi') {
            script = "searchAQUANAVI.php";
            timeout = 240000;
        }
    });

    let search_term = getPostData(post_data, "q", "string").replace(/[\\]/g, "");
    if (post_data["q_advanced"] === false) {
        post_data["q_advanced"] = "undefined";
    }
    let search_term_advanced = getPostData(post_data, "q_advanced", "string").replace(/[\\]/g, "");
    let terms = [search_term, search_term_advanced].filter(element => {
        return element !== '';
    });
    let search_term_short = getSearchTermShort(terms.join(" and "));

    // take search_term(s) and write them to the element with id #search_term
    writeSearchTerm('search_term', search_term_short, terms.join(" "));
    if (service === "openaire") {
        $("#waiting_title_query_prefix").text("project ");
    }
    if (service === "orcid") {
        $("#waiting_title_query_prefix").text("researcher ");
    }


    var check_fallback_interval = null;
var check_fallback_timeout = null;
var progressbar_timeout = null;

const tick_interval = 1;
const tick_increment = 2;


/**
 * Solves the proof-of-work challenge, if required,
 * and subsequently executes the search.
 *
 * Search-related timers are only started once the
 * request has been sent to the server.
 */
async function startSearch() {
    let proof = {};

    // Initialise the progress bar
    $("#progressbar").progressbar();
    $("#progressbar").progressbar("value", 2);

    try {
        if (searchPow === null) {
            throw new Error("Missing search challenge.");
        }

        let nonce = "0";

        if (searchPowRequired) {
            $("#status").text("Preparing your search...");

            nonce = await solveSearchChallenge(
                searchPow.challenge,
                searchPow.difficulty
            );
        } else {
            console.debug("Proof of work not required.");
        }

        proof = {
            pow_challenge: searchPow.challenge,
            pow_nonce: nonce
        };

    } catch (error) {
        console.error("Search challenge failed:", error);

        $("#status").removeClass("animated-ellipsis");
        $("#status").text(
            "Could not initialise your search. Please try again."
        );

        return;
    }

    // Restore the standard waiting message
    $("#status").html(
        search_flow_config.waiting_page_texts.status_waiting
    );

    // Execute the search request
    executeSearchRequest(
        "<?php echo $headstart_path ?>server/services/" + script,
        post_data,
        service,
        search_term_short,
        search_term,
        timeout,
        vis_page,
        proof
    );

    // Start fallback checks after 10 seconds
    check_fallback_timeout = window.setTimeout(function () {
        check_fallback_interval = window.setInterval(
            fallbackCheck,
            4000,
            "<?php echo $headstart_path ?>server/services/getLastVersion.php?service="
                + service + "&vis_id=",
            unique_id,
            vis_page,
            service,
            post_data
        );
    }, 10000);

    // Start the progress bar timer
    progressbar_timeout = window.setTimeout(
        tick_function,
        tick_interval * milliseconds_progressbar
    );
}


// Start the search workflow
startSearch();

</script>