<?php
namespace App\Controller;

use App\Entity\{Department, Employee, Entreprise, User};
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bridge\Doctrine\Form\Type\EntityType;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\Form\Extension\Core\Type\{FileType, TextareaType, TextType};
use Symfony\Component\HttpFoundation\{Request, Response, File\UploadedFile};
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints\File;

#[Route('/departments')]
class DepartmentController extends AbstractController
{
    #[Route('', name: 'department_index')]
    public function index(EntityManagerInterface $entityManager): Response
    {
        $departments = $entityManager->getRepository(Department::class)->findBy(
            ['entreprise' => $this->getEntreprise()], ['name' => 'ASC']
        );
        return $this->render('department/index.html.twig', ['departments' => $departments]);
    }

    #[Route('/new', name: 'department_new')]
    public function new(Request $request, EntityManagerInterface $entityManager): Response
    {
        $department = new Department();
        $department->setEntreprise($this->getEntreprise());

        return $this->saveDepartment(
            $request,
            $entityManager,
            $department,
            'Ajouter un département'
        );
    }

    #[Route('/{id}/edit', name: 'department_edit')]
    public function edit(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $department = $entityManager->getRepository(Department::class)->find($id);
        if (!$department) {
            throw $this->createNotFoundException('Département introuvable.');
        }

        $this->assertEntreprise($department->entreprise);

        return $this->saveDepartment(
            $request,
            $entityManager,
            $department,
            'Modifier le département'
        );
    }

    #[Route('/{id}/delete', name: 'department_delete', methods: ['POST'])]
    public function delete(
        int $id,
        Request $request,
        EntityManagerInterface $entityManager,
    ): Response {
        $department = $entityManager->getRepository(Department::class)->find($id);
        if (!$department) {
            throw $this->createNotFoundException('Département introuvable.');
        }

        $this->assertEntreprise($department->entreprise);

        $token = $request->request->get('_token');
        if ($this->isCsrfTokenValid('del' . $department->id, $token)) {
            foreach ($department->employees as $employee) {
                $employee->department = null;
            }

            $entityManager->remove($department);
            $entityManager->flush();
        }

        return $this->redirectToRoute('department_index');
    }

    private function saveDepartment(
        Request $request,
        EntityManagerInterface $entityManager,
        Department $department,
        string $title,
    ): Response {
        $formBuilder = $this->createFormBuilder($department);

        $formBuilder->add('name', TextType::class, [
            'label' => 'Nom du département',
        ]);
        $formBuilder->add('manager', EntityType::class, [
            'label' => 'Responsable du département',
            'class' => Employee::class,
            'choice_label' => function (Employee $employee) {
                $position = $employee->position ?: 'Employé';
                return $employee->getFullName() . ' — ' . $position;
            },
            'placeholder' => 'Choisir un employé',
            'required' => false,
            'query_builder' => function ($employeeRepository) {
                $queryBuilder = $employeeRepository->createQueryBuilder('employee');
                $queryBuilder->andWhere('employee.entreprise = :entreprise');
                $queryBuilder->setParameter('entreprise', $this->getEntreprise());
                $queryBuilder->orderBy('employee.lastName', 'ASC');
                return $queryBuilder;
            },
        ]);
        $formBuilder->add('description', TextareaType::class, [
            'label' => 'Description',
            'required' => false,
        ]);
        $formBuilder->add('photo', FileType::class, [
            'label' => 'Photo du département',
            'mapped' => false,
            'required' => false,
            'constraints' => [
                new File(
                    maxSize: '5M',
                    mimeTypes: ['image/jpeg', 'image/png', 'image/webp'],
                    mimeTypesMessage: 'Formats acceptés : JPG, PNG ou WEBP.',
                ),
            ],
        ]);

        $form = $formBuilder->getForm();
        $form->handleRequest($request);

        if ($form->isSubmitted() && $form->isValid()) {
            /** @var UploadedFile|null $photo */
            $photo = $form->get('photo')->getData();

            if ($photo) {
                $directory = $this->getParameter('kernel.project_dir') . '/public/uploads/departments';
                if (!is_dir($directory)) {
                    mkdir($directory, 0775, true);
                }

                $extension = $photo->guessExtension();
                $filename = uniqid('department_', true) . '.' . $extension;
                $photo->move($directory, $filename);
                $department->photo = $filename;
            }

            $department->setEntreprise($this->getEntreprise());

            $entityManager->persist($department);
            $entityManager->flush();

            return $this->redirectToRoute('department_index');
        }

        return $this->render('department/form.html.twig', [
            'form' => $form,
            'title' => $title,
            'department' => $department,
            'back' => 'department_index',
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

    private function assertEntreprise(?Entreprise $entreprise): void
    {
        $currentEntreprise = $this->getEntreprise();

        if (!$entreprise || $entreprise->getId() !== $currentEntreprise->getId()) {
            throw $this->createNotFoundException();
        }
    }
}
