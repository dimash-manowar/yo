<?php
class Controller
{
    protected $model;
    protected $views;

    public function __construct()
    {
        $this->loadModel();
        
    }

    public function view(string $view, array $data = []): void
    {
        if (is_array($data)) extract($data);

        $base = BASE_PATH . "Views/";
        $file = $base . $view . ".php";

        if (!file_exists($file)) {
            die("❌ La vista '$view' no existe en: $file");
        }

        // Global header/footer
        include $base . 'Templates/header.php';
        include $file;
        include $base . 'Templates/footer.php';
    }

    public function getView($controller, string $view, $data = [], string $scope = ""): void
    {
        if (is_array($data)) extract($data);

        $base = BASE_PATH . "Views/";
        $viewFile = $base . ucfirst(is_string($controller) ? $controller : get_class($controller)) . "/" . $view . ".php";

        // Layout por scope
        if ($scope === 'usuario') {
            $viewFile = $base . "Usuario/" . $view . ".php";
            $header   = $base . "Usuario/layout/headerUser.php";
            $footer   = $base . "Usuario/layout/footerUser.php";
        } elseif ($scope === 'admin') {
            $viewFile = $base . "Admin/" . $view . ".php";
            $header   = $base . "Admin/layout/headerAdmin.php";
            $footer   = $base . "Admin/layout/footerAdmin.php";
        } else {
            $header   = $base . "Templates/header.php";
            $footer   = $base . "Templates/footer.php";
        }

        if (!file_exists($viewFile)) {
            die("❌ La vista '$viewFile' no existe.");
        }

        if (isset($header) && file_exists($header)) include $header;
        include $viewFile;
        if (isset($footer) && file_exists($footer)) include $footer;
    }





    // Cargar el modelo asociado    
    public function loadModel($modelName = null)
    {
        if ($modelName === null) {
            $modelName = get_class($this) . "Model";
        }

        $file = BASE_PATH . "Models/" . $modelName . ".php";
        if (file_exists($file)) {
            require_once $file;
            if (class_exists($modelName)) {
                $this->model = new $modelName();
            }
        }
    }
    // Añade dentro de tu clase Controller:
    public function json(array $payload, int $code = 200): void
    {
        http_response_code($code);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
        exit; // MUY IMPORTANTE: evita que se añada HTML después del JSON
    }
}
