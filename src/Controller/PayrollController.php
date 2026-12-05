<?php
namespace App\Controller;

use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

// Legacy routes kept only for backward compatibility.
#[Route('/payroll')]
class PayrollController extends AbstractController
{
    #[Route('', name: 'payroll_index')]
    public function index(): Response
    {
        return $this->redirectToRoute('paie_index', [], Response::HTTP_MOVED_PERMANENTLY);
    }

    #[Route('/new', name: 'payroll_new')]
    public function new(): Response
    {
        return $this->redirectToRoute('paie_new', [], Response::HTTP_MOVED_PERMANENTLY);
    }
}
