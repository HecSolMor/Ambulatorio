-- Se puede importar varias veces: no borra datos y no duplica los de prueba.
CREATE DATABASE IF NOT EXISTS ambulatorio_clase CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ambulatorio_clase;

CREATE TABLE IF NOT EXISTS medico (
    id INT AUTO_INCREMENT PRIMARY KEY,
    nombre_apellido VARCHAR(150) NOT NULL,
    especialidad VARCHAR(100) NOT NULL,
    contrasena VARCHAR(255) NOT NULL
) 
ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS paciente (
    id INT AUTO_INCREMENT PRIMARY KEY,
    dni VARCHAR(20) NOT NULL UNIQUE,
    nombre_apellido VARCHAR(150) NOT NULL,
    fecha_nacimiento DATE NOT NULL,
    sexo VARCHAR(30) NOT NULL,
    contrasena VARCHAR(255) NOT NULL
) 
ENGINE=InnoDB;

-- Relación N:M: médicos autorizados para cada paciente.

CREATE TABLE IF NOT EXISTS paciente_medico (
    id_paciente INT NOT NULL,
    id_medico INT NOT NULL,
    PRIMARY KEY (id_paciente,id_medico),
    FOREIGN KEY (id_paciente) REFERENCES paciente(id),
    FOREIGN KEY (id_medico) REFERENCES medico(id)
) 
ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS consulta (
    id INT AUTO_INCREMENT PRIMARY KEY,
    id_medico INT NOT NULL,
    id_paciente INT NOT NULL,
    fecha DATE NOT NULL,
    sintomatologia TEXT NOT NULL,
    diagnostico TEXT NULL,
    estado ENUM('pendiente','realizada') NOT NULL DEFAULT 'pendiente',
    FOREIGN KEY (id_medico) REFERENCES medico(id),
    FOREIGN KEY (id_paciente) REFERENCES paciente(id),
    INDEX (id_medico,fecha), INDEX (id_paciente,fecha)
) 
ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS medicamento (
    nombre VARCHAR(150) PRIMARY KEY
) 
ENGINE=InnoDB;

-- Se descompone la posología del modelo original en campos consultables.
CREATE TABLE IF NOT EXISTS receta (
    id_consulta INT NOT NULL,
    nombre_medicamento VARCHAR(150) NOT NULL,
    cantidad VARCHAR(99) NOT NULL,
    frecuencia VARCHAR(99) NOT NULL,
    dias INT UNSIGNED NOT NULL,
    cronica BOOLEAN NOT NULL DEFAULT FALSE,
    fecha_inicio DATE NOT NULL,
    fecha_fin DATE NOT NULL,
    PRIMARY KEY (id_consulta,nombre_medicamento),
    FOREIGN KEY (id_consulta) REFERENCES consulta(id),
    FOREIGN KEY (nombre_medicamento) REFERENCES medicamento(nombre)
) 

ENGINE=InnoDB;

-- Datos totalmente ficticios para pruebas. Contraseña común: Demo1234.
INSERT IGNORE INTO medico (id,nombre_apellido,especialidad,contrasena) VALUES
(1,'Ana Martín','CABECERA','$2y$12$y0s7XX1pSWzl6dX4I6g8Q.0ZIEOEHqdpQUEZW4jRmx8q4W/8GGtWC'),
(2,'Pablo Ruiz','CARDIOLOGÍA','$2y$12$y0s7XX1pSWzl6dX4I6g8Q.0ZIEOEHqdpQUEZW4jRmx8q4W/8GGtWC'),
(3,'Laura López','DERMATOLOGÍA','$2y$12$y0s7XX1pSWzl6dX4I6g8Q.0ZIEOEHqdpQUEZW4jRmx8q4W/8GGtWC');

INSERT IGNORE INTO paciente (id,dni,nombre_apellido,fecha_nacimiento,sexo,contrasena) VALUES
(1,'DEMO001','María Ejemplo','1990-04-15','F','$2y$12$y0s7XX1pSWzl6dX4I6g8Q.0ZIEOEHqdpQUEZW4jRmx8q4W/8GGtWC'),
(2,'DEMO002','Luis Ejemplo','1985-09-10','M','$2y$12$y0s7XX1pSWzl6dX4I6g8Q.0ZIEOEHqdpQUEZW4jRmx8q4W/8GGtWC');

INSERT IGNORE INTO paciente_medico VALUES 
(1,1),(1,2),(2,1);

INSERT IGNORE INTO medicamento VALUES 
('Medicamento A'),('Medicamento B'),('MedicamentoC');

INSERT IGNORE INTO consulta (id,id_medico,id_paciente,fecha,sintomatologia,diagnostico,estado) VALUES
(1,1,1,CURRENT_DATE,'Síntomas de prueba',NULL,'pendiente'),
(2,1,1,DATE_SUB(CURRENT_DATE,INTERVAL 3 DAY),'Consulta de ejemplo','Diagnóstico ficticio','realizada'),
(3,1,2,CURRENT_DATE,'Otro paciente de prueba',NULL,'pendiente'),
(4,2,1,DATE_ADD(CURRENT_DATE,INTERVAL (CASE DAYOFWEEK(CURRENT_DATE) WHEN 6 THEN 3 WHEN 7 THEN 2 ELSE 1 END) DAY),'',NULL,'pendiente');

INSERT IGNORE INTO receta VALUES 
(2,'Medicamento A','Cantidad de ejemplo','Frecuencia de ejemplo',7,FALSE,DATE_SUB(CURRENT_DATE,INTERVAL 3 DAY), DATE_ADD(CURRENT_DATE,INTERVAL 3 DAY));