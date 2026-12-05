<?php
namespace App\Controller;

use App\Entity\BulletinPaie;
use App\Entity\Department;
use App\Entity\Employee;
use App\Entity\Entreprise;
use App\Entity\LeaveRequest;
use App\Entity\User;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

class DashboardController extends AbstractController
{
    #[Route('/', name: 'app_dashboard')]
    public function index(EntityManagerInterface $entityManager): Response
    {
        $entreprise = $this->getEntreprise();

        $employees = $entityManager->getRepository(Employee::class)->findBy([
            'entreprise' => $entreprise,
        ]);
        $totalEmployees = count($employees);

        $labels = [];
        $data = [];

        for ($monthOffset = 11; $monthOffset >= 0; $monthOffset--) {
            $monthEnd = new \DateTime('last day of -' . $monthOffset . ' month');
            $labels[] = $monthEnd->format('M');

            $employeesAtDate = 0;
            foreach ($employees as $employee) {
                if ($employee->hireDate <= $monthEnd) {
                    $employeesAtDate++;
                }
            }

            $data[] = $employeesAtDate;
        }

        $today = new \DateTime('today');

        $pendingLeaves = $entityManager->getRepository(LeaveRequest::class)->findBy([
            'status' => LeaveRequest::PENDING,
        ]);

        $pendingCount = 0;
        foreach ($pendingLeaves as $leaveRequest) {
            $employee = $leaveRequest->employee;
            if ($employee && $employee->entreprise === $entreprise) {
                $pendingCount++;
            }
        }

        $approvedLeaves = $entityManager->getRepository(LeaveRequest::class)->findBy([
            'status' => LeaveRequest::APPROVED,
        ]);

        $employeesOnLeave = [];
        foreach ($approvedLeaves as $leaveRequest) {
            $employee = $leaveRequest->employee;

            if (!$employee || $employee->entreprise !== $entreprise) {
                continue;
            }

            if ($leaveRequest->startDate <= $today && $leaveRequest->endDate >= $today) {
                $employeesOnLeave[$employee->id] = true;
            }
        }

        $employeesOnLeaveCount = count($employeesOnLeave);

        $bulletins = $entityManager->getRepository(BulletinPaie::class)->findBy([
            'period' => date('Y-m'),
        ]);

        $bonusesCount = 0;
        foreach ($bulletins as $bulletin) {
            $employee = $bulletin->employee;
            if ($employee && $employee->entreprise === $entreprise && $bulletin->bonus > 0) {
                $bonusesCount++;
            }
        }

        $departmentCount = $entityManager->getRepository(Department::class)->count([
            'entreprise' => $entreprise,
        ]);

        $percentage = 0;
        if ($totalEmployees > 0) {
            $percentage = round($employeesOnLeaveCount / $totalEmployees * 100);
        }

        return $this->render('dashboard.html.twig', [
            'total' => $totalEmployees,
            'departments' => $departmentCount,
            'pending' => $pendingCount,
            'bonuses' => $bonusesCount,
            'labels' => $labels,
            'data' => $data,
            'onLeave' => $employeesOnLeaveCount,
            'percent' => $percentage,
        ]);
    }

    private function getEntreprise(): Entreprise
    {
        $user = $this->getUser();

        if (!$user instanceof User || !$user->getEntreprise()) {
            throw $this->createAccessDeniedException('Aucune entreprise associée à ce compte RH.');
        }

        return $user->getEntreprise();
    }
}
