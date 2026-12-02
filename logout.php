<?php
session_start(); 
session_unset(); 
session_destroy(); 

// Redireciona a pessoa de volta para a página inicial
header("Location: index.html");
exit;
?>