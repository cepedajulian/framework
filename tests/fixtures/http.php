<?php
header('Content-Type: application/json');
http_response_code(201);
echo json_encode(['data'=>json_decode(file_get_contents('php://input'))]);
