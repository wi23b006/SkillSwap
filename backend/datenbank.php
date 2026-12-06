
<?php

mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

try {

    // online environment (alwaysdata)
    if (str_starts_with(__DIR__, "/home/skillswap/")) {

        $server = "mysql-skillswap.alwaysdata.net";
        $user = "skillswap_app";
        $database = "skillswap_db";

        // load password from private server directory
        $password = file_get_contents(
            "/home/skillswap/skillswap-private/db-password"
        );

        if ($password === false || $password === "") {
            throw new RuntimeException("Database password missing");
        }

        // establish encrypted database connection
        $conn = mysqli_init();

        $conn->ssl_set(
            null,
            null,
            "/etc/ssl/certs/ca-certificates.crt",
            null,
            null
        );

        $conn->options(
            MYSQLI_OPT_SSL_VERIFY_SERVER_CERT,
            true
        );

        $conn->real_connect(
            $server,
            $user,
            $password,
            $database,
            3306,
            null,
            MYSQLI_CLIENT_SSL
        );

    } else {

        // local development environment (XAMPP)
        $server = "localhost";
        $user = "root";
        $password = "";
        $database = "skillswap";

        $conn = new mysqli(
            $server,
            $user,
            $password,
            $database
        );
    }

    $conn->set_charset("utf8mb4");

} catch (Throwable $e) {

    error_log($e->getMessage());
    http_response_code(500);
    exit("Database connection failed");

}
