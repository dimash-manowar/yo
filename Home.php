<?php
class Home extends Controller
{
    public function __construct()
    {
        parent::__construct();
    }

    public function index()
    {
        $data['page_title'] = 'Inicio - Orion3D';      
        
        $this->view('Home/index', $data);
    }
}
