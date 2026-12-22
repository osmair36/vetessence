# Biblioteca Clínica, Modelos SOAP, Farmacologia e Controle de Peso

Módulo clínico integrado ao Prontuário (`MedicalRecordForm`), à Prescrição (`PrescriptionController`) e ao Controle de Peso (`WeightRecordController`), com governança editorial versionada e aprovação técnica restrita a médicos-veterinários com CRMV cadastrado.

## Acesso

Menu lateral **Atendimento**:
- **Biblioteca Clínica** (`/biblioteca-clinica`) — permissão `clinical-library.view`
- **Prontuários** (`/medical-records`) — modelos SOAP e busca rápida integrados
- **Prescrições** (`/prescriptions/create`) — verificador de interações e posologia em tempo real
- **Controle de Peso** (`/weight-records`) — gráfico evolutivo Chart.js, variação kg/% e alertas informativos

---

## 1. Biblioteca Clínica (`/biblioteca-clinica?tab=library`)

Catálogo estruturado de patologias e protocolos veterinários contendo:
- Espécie, especialidade, sinais clínicos, exames sugeridos, protocolos, conduta/tratamento, orientações ao tutor e **fonte bibliográfica obrigatória**.
- Apenas conteúdos com status **Aprovado (RT/CRMV)** aparecem na busca rápida integrada ao Prontuário (`/biblioteca-clinica/pesquisa`).

---

## 2. Modelos de Atendimento SOAP (`/biblioteca-clinica?tab=templates`)

Modelos configuráveis por especialidade e tipo de atendimento com as 4 seções clínicas (**S** Subjetivo, **O** Objetivo, **A** Avaliação e **P** Plano).
- No Prontuário (`MedicalRecordForm`), o veterinário seleciona um modelo SOAP aprovado e clica em **Aplicar SOAP** para pré-preencher campos ainda vazios sem sobrescrever texto já digitado.
- **Preservação de receitas estruturadas:** editar um prontuário preserva integralmente prescrições estruturadas (`prescription_items`) e prescrições assinadas digitalmente.

---

## 3. Farmacologia Integrada e Interações (`/biblioteca-clinica?tab=pharmacology`)

- **Bulário Veterinário (`drug_formulary`):** faixa posológica mínima/máxima por espécie (`mg/kg`, `mcg/kg`, `mL/kg`, `UI/kg`), dose máxima absoluta, via, frequência, duração, contraindicações, avisos por espécie e fonte bibliográfica.
- **Segurança posológica:** o sistema **nunca inventa nem extrapola doses humanas ou entre espécies diferentes** — se não houver referência cadastrada para a espécie do paciente, informa explicitamente a ausência de referência.
- **Calculadora Posológica Veterinária:** reativa em tempo real (`Livewire v3`), aplicando teto de dose máxima com aviso explícito quando a dose bruta por peso ultrapassa o limite.
- **Verificador na Prescrição (`POST /farmacologia/verificar-prescricao`):** na tela de Nova/Editar Receita, o botão **Verificar Interações e Posologia** cruza todos os medicamentos informados contra `drug_interactions` (busca case-insensitive) e `drug_formulary`, destacando interações, sobredose, incompatibilidade de espécie, contraindicações e alertas de conteúdo não aprovado.

---

## 4. Acompanhamento de Peso (`/weight-records`)

- **Cálculo automático de variação (`WeightTrackingService`):** toda nova medição (manual ou sincronizada automaticamente de `vital_signs.weight` no Prontuário) calcula `variation_kg`, `variation_percent` e `alert_level` (`normal`, `attention` ≥ 5%, `alert` ≥ 10%).
- **Gráfico evolutivo:** selecione qualquer paciente no filtro superior (ou clique no nome do pet na tabela) para visualizar o gráfico Chart.js e o resumo evolutivo.
- **Sem diagnóstico automático:** os alertas de variação ponderal são estritamente informativos para apoio à avaliação do médico-veterinário.

---

## 5. Governança Editorial e Revisões Imutáveis (`/biblioteca-clinica?tab=governance`)

- **Fluxo editorial:** `Rascunho` → `Em Revisão Técnica` → `Aprovado (RT/CRMV)` → `Desatualizado` / `Arquivado`.
- **Aprovação restrita:** exige simultaneamente permissão `clinical-library.approve` **e** número de **CRMV válido** cadastrado no perfil do aprovador.
- **Versionamento imutável (`clinical_content_revisions`):** toda criação, edição (que incrementa a versão e retorna para `Rascunho` até nova aprovação), revisão, aprovação ou mudança de status grava snapshot imutável que não pode ser editado nem excluído.
