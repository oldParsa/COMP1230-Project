<?php

use App\Controllers\ApiController;
use App\Controllers\GroupController;
use App\Controllers\MembershipController;
use App\Controllers\PageController;
use App\Controllers\UserController;
use App\Models\MembershipModel;

$file = __DIR__ . parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
if (PHP_SAPI === 'cli-server' && is_file($file) && basename($file) !== 'index.php') {
    return false;
}

require __DIR__ . '/../bootstrap.php';

$id = 0;
$action = null;

if (count($parts) >= 2 && count($parts) <= 3 && $parts[0] === 'groups' && ctype_digit($parts[1])) {
    $id = (int) $parts[1];
    $action = $parts[2] ?? '';
}

match (true) {
    $method === 'GET' && $parts === [] => (new GroupController())->index(),

    $method === 'GET' && $parts === ['register'] => (new UserController())->registerForm(),
    $method === 'POST' && $parts === ['register'] => (new UserController())->register(),
    $method === 'GET' && $parts === ['login'] => (new UserController())->loginForm(),
    $method === 'POST' && $parts === ['login'] => (new UserController())->login(),
    $method === 'POST' && $parts === ['logout'] => (new UserController())->logout(),

    $method === 'GET' && $parts === ['groups', 'add'] => (new GroupController())->addForm(),
    $method === 'POST' && $parts === ['groups', 'add'] => (new GroupController())->add(),

    $method === 'GET' && $action === '' => (new MembershipController(new MembershipModel(db())))->show($id),
    $method === 'GET' && $action === 'edit' => (new GroupController())->editForm($id),
    $method === 'POST' && $action === 'edit' => (new GroupController())->edit($id),
    $method === 'POST' && $action === 'delete' => (new GroupController())->delete($id),
    $method === 'POST' && $action === 'join' => (new MembershipController(new MembershipModel(db())))->join($id),
    $method === 'POST' && $action === 'leave' => (new MembershipController(new MembershipModel(db())))->leave($id),
    $method === 'GET' && $action === 'members.csv' => (new MembershipController(new MembershipModel(db())))->membersCsv($id),

    $method === 'GET' && $parts === ['my-groups'] => (new MembershipController(new MembershipModel(db())))->myGroups(),
    $method === 'GET' && $parts === ['team'] => (new PageController())->team(),
    $method === 'GET' && $parts === ['api', 'groups', 'upcoming'] => (new ApiController(new MembershipModel(db())))->upcoming(),

    default => notFound(),
};
