<?php

namespace App\Form\Type;

use Symfony\Component\Form\AbstractType;
use Symfony\Component\Form\Extension\Core\Type\CheckboxType;
use Symfony\Component\Form\Extension\Core\Type\TextareaType;
use Symfony\Component\Form\Extension\Core\Type\UrlType;
use Symfony\Component\Form\FormBuilderInterface;
use Symfony\Component\Validator\Constraints\Length;
use Symfony\Component\Validator\Constraints\Url;

class ItemTestType extends AbstractType
{
    public function buildForm(FormBuilderInterface $builder, array $options): void
    {
        $builder
            ->add('link', UrlType::class, [
                'default_protocol' => null,
                'constraints' => [new Url(requireTld: false), new Length(max: 2048, countUnit: Length::COUNT_BYTES)],
            ])
            ->add('siteconfig', TextareaType::class, [
                'required' => false,
                'constraints' => new Length(max: 65536, countUnit: Length::COUNT_BYTES),
                'attr' => ['maxlength' => 65536],
            ])
            ->add('siteconfig_replace', CheckboxType::class, [
                'required' => false,
                'label' => 'Replace existing site config for the given host',
            ])
        ;
    }
}
