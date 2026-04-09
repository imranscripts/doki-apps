#!/usr/bin/env python3

import argparse
import os
import sys

from pdf2docx import Converter


def parse_args():
    parser = argparse.ArgumentParser(description="Convert a PDF file to DOCX using pdf2docx.")
    parser.add_argument("--input", required=True, help="Path to the input PDF file")
    parser.add_argument("--output", required=True, help="Path to the output DOCX file")
    return parser.parse_args()


def main():
    args = parse_args()

    input_path = os.path.abspath(args.input)
    output_path = os.path.abspath(args.output)

    if not os.path.isfile(input_path):
        print("Input PDF file was not found.", file=sys.stderr)
        return 2

    os.makedirs(os.path.dirname(output_path), exist_ok=True)

    converter = Converter(input_path)
    try:
        converter.convert(output_path)
    finally:
        converter.close()

    if not os.path.isfile(output_path) or os.path.getsize(output_path) == 0:
        print("pdf2docx did not generate a DOCX file.", file=sys.stderr)
        return 3

    return 0


if __name__ == "__main__":
    try:
        raise SystemExit(main())
    except Exception as exc:
        print(str(exc), file=sys.stderr)
        raise SystemExit(1)
