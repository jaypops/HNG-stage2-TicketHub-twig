<?php
session_start();

// Simple router
$request_uri = parse_url($_SERVER['REQUEST_URI'], PHP_URL_PATH);
$request_uri = str_replace('/ticket-app', '', $request_uri); // Remove base path if needed
$request_method = $_SERVER['REQUEST_METHOD'];

// Load Twig
require_once 'vendor/autoload.php';
$loader = new \Twig\Loader\FilesystemLoader('templates');
$twig = new \Twig\Environment($loader, ['cache' => false]);

// Helper functions
function isAuthenticated() {
    return isset($_SESSION['user_id']);
}

function getCurrentUser() {
    if (isAuthenticated()) {
        $users = json_decode(file_get_contents('data/users.json'), true) ?? [];
        foreach ($users as $user) {
            if ($user['id'] === $_SESSION['user_id']) {
                return $user;
            }
        }
    }
    return null;
}

function getTickets() {
    $file = 'data/tickets.json';
    if (!file_exists($file)) {
        return [];
    }
    return json_decode(file_get_contents($file), true) ?? [];
}

function saveTickets($tickets) {
    if (!is_dir('data')) {
        mkdir('data', 0755, true);
    }
    file_put_contents('data/tickets.json', json_encode($tickets, JSON_PRETTY_PRINT));
}

function getUsers() {
    $file = 'data/users.json';
    if (!file_exists($file)) {
        return [];
    }
    return json_decode(file_get_contents($file), true) ?? [];
}

function saveUsers($users) {
    if (!is_dir('data')) {
        mkdir('data', 0755, true);
    }
    file_put_contents('data/users.json', json_encode($users, JSON_PRETTY_PRINT));
}

// Routes
if ($request_uri === '/' || $request_uri === '') {
    echo $twig->render('home.html.twig', [
        'isAuthenticated' => isAuthenticated(),
        'user' => getCurrentUser()
    ]);
} elseif ($request_uri === '/login' && $request_method === 'GET') {
    if (isAuthenticated()) {
        header('Location: /dashboard');
        exit;
    }
    echo $twig->render('login.html.twig', ['error' => $_GET['error'] ?? null]);
} elseif ($request_uri === '/login' && $request_method === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    
    $users = getUsers();
    $user = null;
    foreach ($users as $u) {
        if ($u['email'] === $email && password_verify($password, $u['password'])) {
            $user = $u;
            break;
        }
    }
    
    if ($user) {
        $_SESSION['user_id'] = $user['id'];
        header('Location: /dashboard');
        exit;
    } else {
        header('Location: /login?error=Invalid credentials');
        exit;
    }
} elseif ($request_uri === '/signup' && $request_method === 'GET') {
    if (isAuthenticated()) {
        header('Location: /dashboard');
        exit;
    }
    echo $twig->render('signup.html.twig', ['error' => $_GET['error'] ?? null]);
} elseif ($request_uri === '/signup' && $request_method === 'POST') {
    $email = $_POST['email'] ?? '';
    $password = $_POST['password'] ?? '';
    $confirmPassword = $_POST['confirmPassword'] ?? '';
    
    if ($password !== $confirmPassword) {
        header('Location: /signup?error=Passwords do not match');
        exit;
    }
    
    $users = getUsers();
    foreach ($users as $u) {
        if ($u['email'] === $email) {
            header('Location: /signup?error=Email already exists');
            exit;
        }
    }
    
    $newUser = [
        'id' => uniqid(),
        'email' => $email,
        'password' => password_hash($password, PASSWORD_DEFAULT)
    ];
    
    $users[] = $newUser;
    saveUsers($users);
    
    $_SESSION['user_id'] = $newUser['id'];
    header('Location: /dashboard');
    exit;
} elseif ($request_uri === '/dashboard') {
    if (!isAuthenticated()) {
        header('Location: /login');
        exit;
    }
    $tickets = getTickets();
    $stats = [
        'total' => count($tickets),
        'open' => count(array_filter($tickets, fn($t) => $t['status'] === 'open')),
        'in_progress' => count(array_filter($tickets, fn($t) => $t['status'] === 'in_progress')),
        'closed' => count(array_filter($tickets, fn($t) => $t['status'] === 'closed'))
    ];
    $recentTickets = array_slice($tickets, -5);
    echo $twig->render('dashboard.html.twig', [
        'user' => getCurrentUser(),
        'stats' => $stats,
        'recentTickets' => $recentTickets
    ]);
} elseif ($request_uri === '/tickets') {
    if (!isAuthenticated()) {
        header('Location: /login');
        exit;
    }
    $tickets = getTickets();
    $status = $_GET['status'] ?? 'all';
    if ($status !== 'all') {
        $tickets = array_filter($tickets, fn($t) => $t['status'] === $status);
    }
    echo $twig->render('tickets.html.twig', [
        'user' => getCurrentUser(),
        'tickets' => $tickets,
        'status' => $status
    ]);
} elseif ($request_uri === '/tickets/create' && $request_method === 'POST') {
    if (!isAuthenticated()) {
        header('Location: /login');
        exit;
    }
    $tickets = getTickets();
    $newTicket = [
        'id' => uniqid(),
        'title' => $_POST['title'] ?? '',
        'description' => $_POST['description'] ?? '',
        'status' => 'open',
        'priority' => $_POST['priority'] ?? 'medium',
        'createdAt' => date('Y-m-d H:i:s')
    ];
    $tickets[] = $newTicket;
    saveTickets($tickets);
    header('Location: /tickets');
    exit;
} elseif (preg_match('/^\/tickets\/(\w+)\/edit$/', $request_uri, $matches) && $request_method === 'POST') {
    if (!isAuthenticated()) {
        header('Location: /login');
        exit;
    }
    $ticketId = $matches[1];
    $tickets = getTickets();
    foreach ($tickets as &$ticket) {
        if ($ticket['id'] === $ticketId) {
            $ticket['title'] = $_POST['title'] ?? $ticket['title'];
            $ticket['description'] = $_POST['description'] ?? $ticket['description'];
            $ticket['status'] = $_POST['status'] ?? $ticket['status'];
            $ticket['priority'] = $_POST['priority'] ?? $ticket['priority'];
            break;
        }
    }
    saveTickets($tickets);
    header('Location: /tickets');
    exit;
} elseif (preg_match('/^\/tickets\/(\w+)\/delete$/', $request_uri, $matches) && $request_method === 'POST') {
    if (!isAuthenticated()) {
        header('Location: /login');
        exit;
    }
    $ticketId = $matches[1];
    $tickets = getTickets();
    $tickets = array_filter($tickets, fn($t) => $t['id'] !== $ticketId);
    saveTickets($tickets);
    header('Location: /tickets');
    exit;
} elseif ($request_uri === '/logout') {
    session_destroy();
    header('Location: /');
    exit;
} else {
    http_response_code(404);
    echo $twig->render('404.html.twig');
}
?>
