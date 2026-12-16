<?php

namespace App\Support;

/**
 * A first list of aptitudes for the teacher to adapt. The README cites the sources the trail was built on.
 */
final class AptitudeCatalog
{
    /**
     * Themes from the "marcas formativas", rewritten as something a teacher can see happening in class.
     *
     * @var list<array{name: string, description: string}>
     */
    public const STARTER = [
        ['name' => 'Domínio da matéria', 'description' => 'Usa os conceitos e as técnicas da aula para resolver uma situação prática.'],
        ['name' => 'Visão crítica', 'description' => 'Compara caminhos, relaciona causas e consequências e justifica o que decidiu.'],
        ['name' => 'Criatividade e iniciativa', 'description' => 'Propõe soluções próprias e adapta o plano quando algo muda.'],
        ['name' => 'Colaboração e comunicação', 'description' => 'Trabalha com o grupo e explica as ideias de um jeito que os outros entendem.'],
        ['name' => 'Autonomia digital', 'description' => 'Escolhe a ferramenta certa, confere as informações e cuida da segurança na internet.'],
        ['name' => 'Atitude sustentável', 'description' => 'Age com respeito e usa bem o tempo, os materiais e a energia.'],
    ];
}
